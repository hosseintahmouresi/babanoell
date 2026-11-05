<?php
declare(strict_types=1);

namespace Babanoell\Auth\UseCases\Login;

use Babanoell\Auth\Platform\PayloadAuth;
use Babanoell\Auth\Platform\ServiceAuth;

final class SmsLoginDelivery
{
    public function __construct(private readonly string $base, private readonly int $patternId, private readonly string $secret) {}

    public function __invoke(string $mobile, string $code, string $challenge): bool
    {
        $path = '/api/v1/sms/send-pattern';
        $body = json_encode(['to'=>$mobile, 'pattern_id'=>$this->patternId, 'variables'=>[$code]], JSON_THROW_ON_ERROR);
        $headers = ServiceAuth::outbound('identity', 'POST', $path, $body, $this->secret);
        $headers['Content-Type'] = 'application/json';
        $headers['Accept'] = 'application/json';
        $headers['Idempotency-Key'] = 'sms-login-'.$challenge;
        $headers['X-Noel-Payload-Signature'] = PayloadAuth::sign('identity', $headers['X-Noel-Timestamp'],
            $headers['X-Request-Id'], 'POST', $path, $body, $this->secret);
        $handle = curl_init(rtrim($this->base, '/').$path);
        if ($handle === false) return false;
        try {
            curl_setopt_array($handle, [
                CURLOPT_POST=>true, CURLOPT_POSTFIELDS=>$body, CURLOPT_RETURNTRANSFER=>true,
                CURLOPT_CONNECTTIMEOUT=>4, CURLOPT_TIMEOUT=>15, CURLOPT_FOLLOWLOCATION=>false,
                CURLOPT_HTTPHEADER=>array_map(static fn ($value, $key): string => $key.': '.$value, $headers, array_keys($headers)),
            ]);
            $raw = curl_exec($handle);
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $reply = is_string($raw) ? json_decode($raw, true) : null;
            return $status >= 200 && $status < 300 && ($reply['data']['accepted'] ?? false) === true;
        } finally {
            curl_close($handle);
        }
    }
}
