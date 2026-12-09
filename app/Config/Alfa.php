<?php

namespace Config;

use CodeIgniter\Config\BaseConfig;

/**
 * ALfA platform settings. Every value can be overridden in .env as `alfa.<name>`.
 */
class Alfa extends BaseConfig
{
    /** Password every new account starts with (product decision, see docs/05-decisions.md). */
    public string $defaultPassword = 'alfafln';

    /** HS256 signing key for access tokens. Must be set in .env (alfa.jwtSecret), 32+ chars. */
    public string $jwtSecret = '';

    public string $jwtIssuer = 'alfafln-api';

    /** Access token lifetime in seconds. */
    public int $accessTtl = 900;

    /** Refresh token lifetime in seconds (30 days). */
    public int $refreshTtl = 2592000;

    /** OTP settings for forgot-password. */
    public int $otpLength      = 6;
    public int $otpTtl         = 300;
    public int $otpMaxAttempts = 5;
    /** Minimum seconds between two OTPs to the same mobile. */
    public int $otpResendAfter = 60;

    /**
     * When true (local/staging only) the OTP is not sent by SMS: it is written to the log
     * and returned in the API response as `debug_otp`. Never true in production.
     */
    public bool $otpDebug = false;

    /** MSG91 (https://msg91.com) — OTP API v5. */
    public string $msg91AuthKey    = '';
    public string $msg91TemplateId = '';
    public string $msg91BaseUrl    = 'https://control.msg91.com/api/v5';

    /** Comma-separated list of front-end origins allowed by CORS (Amplify URLs). */
    public string $corsOrigins = 'http://localhost:5173';
}
