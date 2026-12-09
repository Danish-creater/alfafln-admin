<?php

namespace App\Services;

use App\Libraries\ApiException;
use Config\Alfa;

/**
 * Sends OTPs through MSG91's OTP API v5. We generate and verify the OTP ourselves
 * (hashed in otp_requests) and pass it to MSG91 only for delivery, so verification
 * does not depend on MSG91 being reachable.
 *
 * Needs alfa.msg91AuthKey and alfa.msg91TemplateId (a DLT-approved template containing ##OTP##).
 */
class Msg91
{
    public function __construct(private ?Alfa $cfg = null)
    {
        $this->cfg ??= config(Alfa::class);
    }

    public function isConfigured(): bool
    {
        return $this->cfg->msg91AuthKey !== '' && $this->cfg->msg91TemplateId !== '';
    }

    /** @return string|null MSG91 request id */
    public function sendOtp(string $mobile, string $otp): ?string
    {
        if (! $this->isConfigured()) {
            throw new ApiException('SMS_NOT_CONFIGURED', 'SMS is not set up yet. Please contact your administrator.', 503);
        }

        $url = $this->cfg->msg91BaseUrl . '/otp?' . http_build_query([
            'template_id' => $this->cfg->msg91TemplateId,
            'mobile'      => '91' . $mobile,
            'otp'         => $otp,
            'otp_expiry'  => (int) ceil($this->cfg->otpTtl / 60),
        ]);

        $client = service('curlrequest', ['timeout' => 10, 'http_errors' => false]);
        $res    = $client->post($url, [
            'headers' => ['authkey' => $this->cfg->msg91AuthKey, 'accept' => 'application/json', 'content-type' => 'application/json'],
            'body'    => '{}',
        ]);
        $body = json_decode((string) $res->getBody(), true) ?? [];

        if ($res->getStatusCode() >= 300 || ($body['type'] ?? '') !== 'success') {
            log_message('error', 'MSG91 OTP failed for {m}: {b}', ['m' => substr($mobile, -4), 'b' => (string) $res->getBody()]);

            throw new ApiException('SMS_FAILED', 'Could not send the OTP. Please try again in a minute.', 502);
        }

        return $body['request_id'] ?? null;
    }
}
