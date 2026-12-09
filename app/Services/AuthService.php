<?php

namespace App\Services;

use App\Libraries\ApiException;
use Config\Alfa;
use Config\Database;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Throwable;

/**
 * Login with mobile + password, JWT access tokens, rotating refresh tokens,
 * and forgot-password by OTP. Username is always the 10-digit mobile number.
 */
class AuthService
{
    private Alfa $cfg;
    private $db;

    public function __construct()
    {
        $this->cfg = config(Alfa::class);
        $this->db  = Database::connect();
        if (strlen($this->cfg->jwtSecret) < 32) {
            throw new ApiException('SERVER_CONFIG', 'alfa.jwtSecret must be set to 32 or more characters', 500);
        }
    }

    public static function normaliseMobile(?string $m): string
    {
        $m = preg_replace('/\D/', '', (string) $m);
        if (strlen($m) === 12 && str_starts_with($m, '91')) {
            $m = substr($m, 2);
        }

        return $m;
    }

    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT);
    }

    /** @return array{access_token:string,refresh_token:string,expires_in:int,user:array} */
    public function login(string $mobile, string $password, ?string $device = null): array
    {
        $mobile = self::normaliseMobile($mobile);
        $user   = $this->db->table('users')->where('mobile', $mobile)->where('deleted_at', null)->get()->getRowArray();

        if (! $user || ! password_verify($password, $user['password_hash'])) {
            throw new ApiException('BAD_CREDENTIALS', 'Mobile number or password is wrong', 401);
        }
        if ($user['status'] !== 'active') {
            throw new ApiException('ACCOUNT_SUSPENDED', 'This account is suspended. Please contact your administrator.', 403);
        }

        $this->db->table('users')->where('id', $user['id'])->update(['last_login_at' => date('Y-m-d H:i:s')]);

        return $this->issue($user, $device);
    }

    public function issue(array $user, ?string $device = null): array
    {
        $now    = time();
        $access = JWT::encode([
            'iss'  => $this->cfg->jwtIssuer,
            'sub'  => (int) $user['id'],
            'role' => $user['role'],
            'iat'  => $now,
            'exp'  => $now + $this->cfg->accessTtl,
        ], $this->cfg->jwtSecret, 'HS256');

        $refresh = bin2hex(random_bytes(32));
        $this->db->table('refresh_tokens')->insert([
            'user_id'      => $user['id'],
            'token_hash'   => hash('sha256', $refresh),
            'device_label' => $device ? substr($device, 0, 120) : null,
            'expires_at'   => date('Y-m-d H:i:s', $now + $this->cfg->refreshTtl),
        ]);

        return [
            'access_token'  => $access,
            'refresh_token' => $refresh,
            'expires_in'    => $this->cfg->accessTtl,
            'user'          => UserPresenter::me($user),
        ];
    }

    /** Verify an access token and return the user id. */
    public function verifyAccess(string $jwt): int
    {
        try {
            $claims = JWT::decode($jwt, new Key($this->cfg->jwtSecret, 'HS256'));
        } catch (Throwable) {
            throw new ApiException('TOKEN_INVALID', 'Please sign in again', 401);
        }

        return (int) $claims->sub;
    }

    /** Swap a refresh token for a new pair; the old refresh token stops working. */
    public function refresh(string $refreshToken): array
    {
        $row = $this->db->table('refresh_tokens')->where('token_hash', hash('sha256', $refreshToken))->get()->getRowArray();
        if (! $row || $row['revoked_at'] !== null || strtotime($row['expires_at']) < time()) {
            throw new ApiException('REFRESH_INVALID', 'Please sign in again', 401);
        }
        $this->db->table('refresh_tokens')->where('id', $row['id'])->update(['revoked_at' => date('Y-m-d H:i:s')]);

        $user = $this->db->table('users')->where('id', $row['user_id'])->where('deleted_at', null)->get()->getRowArray();
        if (! $user || $user['status'] !== 'active') {
            throw new ApiException('REFRESH_INVALID', 'Please sign in again', 401);
        }

        return $this->issue($user, $row['device_label']);
    }

    public function logout(string $refreshToken): void
    {
        $this->db->table('refresh_tokens')->where('token_hash', hash('sha256', $refreshToken))
            ->update(['revoked_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Start forgot-password: send an OTP if the mobile has an account.
     * Always answers the same way, so it cannot be used to discover registered numbers.
     */
    public function forgotPassword(string $mobile, ?string $ip = null): array
    {
        $mobile = self::normaliseMobile($mobile);
        if (! preg_match('/^[6-9]\d{9}$/', $mobile)) {
            throw new ApiException('VALIDATION', 'Enter a 10-digit mobile number', 422, ['mobile' => 'Invalid mobile number']);
        }

        $out  = ['sent' => true, 'expires_in' => $this->cfg->otpTtl, 'resend_after' => $this->cfg->otpResendAfter];
        $user = $this->db->table('users')->select('id, status')->where('mobile', $mobile)->where('deleted_at', null)->get()->getRowArray();
        if (! $user || $user['status'] !== 'active') {
            return $out;
        }

        $last = $this->db->table('otp_requests')->where(['mobile' => $mobile, 'purpose' => 'reset_password'])
            ->orderBy('id', 'DESC')->get(1)->getRowArray();
        if ($last && time() - strtotime($last['created_at']) < $this->cfg->otpResendAfter) {
            throw new ApiException('OTP_TOO_SOON', 'Please wait a minute before asking for a new OTP', 429);
        }

        $otp = str_pad((string) random_int(0, 10 ** $this->cfg->otpLength - 1), $this->cfg->otpLength, '0', STR_PAD_LEFT);
        $ref = null;
        if ($this->cfg->otpDebug) {
            log_message('notice', 'DEBUG OTP for {m}: {o}', ['m' => $mobile, 'o' => $otp]);
            $out['debug_otp'] = $otp;
        } else {
            $ref = (new Msg91($this->cfg))->sendOtp($mobile, $otp);
        }

        $this->db->table('otp_requests')->insert([
            'mobile'       => $mobile,
            'code_hash'    => password_hash($otp, PASSWORD_BCRYPT),
            'purpose'      => 'reset_password',
            'expires_at'   => date('Y-m-d H:i:s', time() + $this->cfg->otpTtl),
            'ip'           => $ip,
            'provider_ref' => $ref,
        ]);

        return $out;
    }

    /** Finish forgot-password: check the OTP, set the new password, sign out every device. */
    public function resetPassword(string $mobile, string $otp, string $newPassword): void
    {
        $mobile = self::normaliseMobile($mobile);
        self::assertPasswordOk($newPassword);

        $req = $this->db->table('otp_requests')->where(['mobile' => $mobile, 'purpose' => 'reset_password', 'consumed_at' => null])
            ->orderBy('id', 'DESC')->get(1)->getRowArray();
        if (! $req || strtotime($req['expires_at']) < time()) {
            throw new ApiException('OTP_EXPIRED', 'The OTP has expired. Please ask for a new one.', 422, ['otp' => 'Expired']);
        }
        if ((int) $req['attempts'] >= $this->cfg->otpMaxAttempts) {
            throw new ApiException('OTP_LOCKED', 'Too many wrong tries. Please ask for a new OTP.', 429, ['otp' => 'Too many tries']);
        }
        if (! password_verify(trim($otp), $req['code_hash'])) {
            $this->db->table('otp_requests')->where('id', $req['id'])->set('attempts', 'attempts + 1', false)->update();

            throw new ApiException('OTP_WRONG', 'The OTP is not correct', 422, ['otp' => 'Wrong OTP']);
        }

        $user = $this->db->table('users')->select('id')->where('mobile', $mobile)->where('deleted_at', null)->get()->getRowArray();
        if (! $user) {
            throw new ApiException('OTP_WRONG', 'The OTP is not correct', 422, ['otp' => 'Wrong OTP']);
        }

        $now = date('Y-m-d H:i:s');
        $this->db->transStart();
        $this->db->table('otp_requests')->where('id', $req['id'])->update(['consumed_at' => $now]);
        $this->setPassword((int) $user['id'], $newPassword);
        $this->db->transComplete();
    }

    public function changePassword(int $userId, string $current, string $new): void
    {
        $u = $this->db->table('users')->select('password_hash')->where('id', $userId)->get()->getRowArray();
        if (! $u || ! password_verify($current, $u['password_hash'])) {
            throw new ApiException('BAD_CREDENTIALS', 'Current password is wrong', 422, ['current_password' => 'Wrong password']);
        }
        self::assertPasswordOk($new);
        $this->setPassword($userId, $new);
    }

    /** Set a password and revoke all refresh tokens. Pass null to go back to the default password. */
    public function setPassword(int $userId, ?string $password): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('users')->where('id', $userId)->update([
            'password_hash'       => self::hash($password ?? $this->cfg->defaultPassword),
            'password_changed_at' => $password === null ? null : $now,
            'updated_at'          => $now,
        ]);
        $this->db->table('refresh_tokens')->where(['user_id' => $userId, 'revoked_at' => null])->update(['revoked_at' => $now]);
    }

    public static function assertPasswordOk(string $p): void
    {
        if (mb_strlen($p) < 6) {
            throw new ApiException('VALIDATION', 'Password must be at least 6 characters', 422, ['password' => 'At least 6 characters']);
        }
    }
}
