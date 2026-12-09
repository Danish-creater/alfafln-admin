<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\BaseApi;
use App\Services\AuthService;
use App\Services\UserPresenter;

class Auth extends BaseApi
{
    /** POST /auth/login {mobile, password} */
    public function login()
    {
        return $this->handle(function () {
            $b = $this->body();
            $this->check($b, ['mobile' => 'required', 'password' => 'required']);

            return $this->ok((new AuthService())->login((string) $b['mobile'], (string) $b['password'], $this->request->getUserAgent()->getAgentString()));
        });
    }

    /** POST /auth/refresh {refresh_token} */
    public function refresh()
    {
        return $this->handle(function () {
            $b = $this->body();
            $this->check($b, ['refresh_token' => 'required']);

            return $this->ok((new AuthService())->refresh((string) $b['refresh_token']));
        });
    }

    /** POST /auth/logout {refresh_token} */
    public function logout()
    {
        return $this->handle(function () {
            $b = $this->body();
            if (! empty($b['refresh_token'])) {
                (new AuthService())->logout((string) $b['refresh_token']);
            }

            return $this->ok(['signed_out' => true]);
        });
    }

    /** POST /auth/forgot-password {mobile} — sends an OTP by SMS (MSG91). */
    public function forgotPassword()
    {
        return $this->handle(function () {
            $b = $this->body();
            $this->check($b, ['mobile' => 'required']);

            return $this->ok((new AuthService())->forgotPassword((string) $b['mobile'], $this->request->getIPAddress()));
        });
    }

    /** POST /auth/reset-password {mobile, otp, password} */
    public function resetPassword()
    {
        return $this->handle(function () {
            $b = $this->body();
            $this->check($b, ['mobile' => 'required', 'otp' => 'required', 'password' => 'required']);
            (new AuthService())->resetPassword((string) $b['mobile'], (string) $b['otp'], (string) $b['password']);

            return $this->ok(['password_reset' => true]);
        });
    }

    /** GET /me */
    public function me()
    {
        return $this->handle(fn () => $this->ok(UserPresenter::me($this->user())));
    }

    /** PATCH /me {name?, email?, preferred_lang?} */
    public function updateMe()
    {
        return $this->handle(function () {
            $b = array_intersect_key($this->body(), array_flip(['name', 'email', 'preferred_lang']));
            $this->check($b, ['name' => 'permit_empty|min_length[2]|max_length[160]', 'email' => 'permit_empty|valid_email', 'preferred_lang' => 'permit_empty|in_list[hi,en]']);
            if ($b) {
                db_connect()->table('users')->where('id', $this->user()['id'])->update($b + ['updated_at' => date('Y-m-d H:i:s')]);
            }
            $u = db_connect()->table('users')->where('id', $this->user()['id'])->get()->getRowArray();

            return $this->ok(UserPresenter::me($u));
        });
    }

    /** POST /me/password {current_password, password} */
    public function changePassword()
    {
        return $this->handle(function () {
            $b = $this->body();
            $this->check($b, ['current_password' => 'required', 'password' => 'required']);
            $auth = new AuthService();
            $auth->changePassword((int) $this->user()['id'], (string) $b['current_password'], (string) $b['password']);
            // Every other device is signed out; this one gets a fresh pair of tokens.
            $u = db_connect()->table('users')->where('id', $this->user()['id'])->get()->getRowArray();

            return $this->ok(['password_changed' => true] + $auth->issue($u, $this->request->getUserAgent()->getAgentString()));
        });
    }
}
