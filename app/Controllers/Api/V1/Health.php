<?php

namespace App\Controllers\Api\V1;

use App\Controllers\Api\BaseApi;
use Throwable;

class Health extends BaseApi
{
    /** GET /health — load balancer and uptime check. */
    public function index()
    {
        try {
            $db = db_connect()->query('SELECT 1 AS ok')->getRow()->ok === '1' || db_connect()->query('SELECT 1 AS ok')->getRow()->ok === 1;
        } catch (Throwable) {
            $db = false;
        }

        return $this->response->setStatusCode($db ? 200 : 503)->setJSON([
            'data'  => ['status' => $db ? 'ok' : 'degraded', 'database' => $db, 'time' => date('c'), 'version' => '0.2.0'],
            'error' => null,
        ]);
    }
}
