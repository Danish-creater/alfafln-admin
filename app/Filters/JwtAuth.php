<?php

namespace App\Filters;

use App\Libraries\ApiException;
use App\Libraries\AuthContext;
use App\Libraries\Roles;
use App\Services\AuthService;
use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Config\Database;

/**
 * Requires a valid Bearer access token. Optional arguments restrict roles:
 *   'jwt'                          any signed-in user
 *   'jwt:superadmin,state_admin'   only these roles
 */
class JwtAuth implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            return null;
        }

        try {
            $header = $request->getHeaderLine('Authorization');
            if (! preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) {
                throw new ApiException('UNAUTHENTICATED', 'Please sign in', 401);
            }
            $userId = (new AuthService())->verifyAccess($m[1]);
            $user   = Database::connect()->table('users')->where('id', $userId)->where('deleted_at', null)->get()->getRowArray();
            if (! $user || $user['status'] !== 'active') {
                throw new ApiException('UNAUTHENTICATED', 'Please sign in again', 401);
            }
            if ($arguments) {
                $allowed = array_filter(array_map('trim', $arguments), [Roles::class, 'isValid']);
                if (! in_array($user['role'], $allowed, true)) {
                    throw new ApiException('FORBIDDEN', 'You do not have access to this', 403);
                }
            }
            AuthContext::set($user);
        } catch (ApiException $e) {
            return service('response')->setStatusCode($e->status)->setJSON([
                'data'  => null,
                'error' => ['code' => $e->errorCode, 'message' => $e->getMessage()],
            ]);
        }

        return null;
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
        AuthContext::set(null);

        return null;
    }
}
