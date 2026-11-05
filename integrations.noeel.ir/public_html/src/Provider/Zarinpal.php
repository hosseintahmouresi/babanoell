<?php
declare(strict_types=1);
namespace Babanoell\Integrations\Provider;

use Babanoell\Integrations\Http\TransportInterface;
use Babanoell\Integrations\Support\Config;
use Babanoell\Integrations\Support\ProviderException;

/**
 * Zarinpal REST v4 gateway — the online gateway the WordPress site used for the
 * custom-payment page (pardakht-delkhah → zarinpal).
 *
 * Amounts are rial. Request and verify are deliberately separated: the caller
 * stores the authority first, so a lost HTTP response never loses the payment.
 */
final class Zarinpal
{
    private const LIVE = 'https://payment.zarinpal.com';
    private const SANDBOX = 'https://sandbox.zarinpal.com';
    private const AUTHORITY = '/^[A-Za-z0-9]{20,40}$/D';

    public function __construct(private readonly TransportInterface $http) {}

    public function configured(): bool
    {
        return trim(Config::get('INTEGRATIONS_ZARINPAL_MERCHANT_ID')) !== '';
    }

    public function sandbox(): bool
    {
        return Config::get('INTEGRATIONS_ZARINPAL_SANDBOX', '0') === '1';
    }

    private function base(): string
    {
        $fallback = $this->sandbox() ? self::SANDBOX : self::LIVE;
        $url = rtrim(trim(Config::get('INTEGRATIONS_ZARINPAL_PAYMENT_URL', $fallback)), '/');
        $parts = parse_url($url);
        $allowedHost = $this->sandbox() ? 'sandbox.zarinpal.com' : 'payment.zarinpal.com';
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || strtolower((string) ($parts['host'] ?? '')) !== $allowedHost
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])
            || (isset($parts['path']) && $parts['path'] !== '')) {
            throw new ProviderException('zarinpal_url_not_allowed', 503);
        }
        return $url;
    }

    /** Safe diagnostics: the merchant id never leaves the service in clear text. */
    public function configuration(): array
    {
        $merchant = trim(Config::get('INTEGRATIONS_ZARINPAL_MERCHANT_ID'));
        return [
            'configured' => $this->configured(),
            'sandbox' => $this->sandbox(),
            'callback_url' => $this->callbackUrl(),
            'merchant_fingerprint' => $merchant === '' ? null : hash_hmac('sha256', $merchant, Config::requireSecret()),
        ];
    }

    public function callbackUrl(): string
    {
        return trim(Config::get('INTEGRATIONS_ZARINPAL_CALLBACK_URL', 'https://panel.noeel.ir/pay/callback'));
    }

    /**
     * Start a payment. A provider-level rejection is reported as data (the pay
     * page prints the same message the WordPress plugin prints), not as a
     * transport exception, because the intent must still be recorded.
     *
     * @return array{started:bool,authority:?string,payment_url:?string,code:int,message:string}
     */
    public function request(array $b): array
    {
        if (!$this->configured()) throw new ProviderException('zarinpal_not_configured', 503);
        $amount = filter_var($b['amount_rial'] ?? null, FILTER_VALIDATE_INT);
        $callback = $this->callback($b['callback_url'] ?? $this->callbackUrl());
        $description = trim((string) ($b['description'] ?? ''));
        $mobile = trim((string) ($b['mobile'] ?? ''));
        $email = trim((string) ($b['email'] ?? ''));
        if ($amount === false || $amount < 1000 || $amount > 500000000000) throw new \InvalidArgumentException('invalid_zarinpal_amount');
        if ($description === '' || strlen($description) > 255) throw new \InvalidArgumentException('invalid_zarinpal_description');
        if ($mobile !== '' && preg_match('/^09[0-9]{9}$/D', $mobile) !== 1) throw new \InvalidArgumentException('invalid_zarinpal_mobile');
        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) throw new \InvalidArgumentException('invalid_zarinpal_email');

        $metadata = [];
        if ($mobile !== '') $metadata['mobile'] = $mobile;
        if ($email !== '') $metadata['email'] = $email;
        $payload = [
            'merchant_id' => trim(Config::get('INTEGRATIONS_ZARINPAL_MERCHANT_ID')),
            'amount' => $amount,
            'currency' => 'IRR',
            'callback_url' => $callback,
            'description' => $description,
        ];
        if ($metadata !== []) $payload['metadata'] = $metadata;

        $r = $this->http->request('POST', $this->base() . '/pg/v4/payment/request.json', $payload,
            ['Content-Type' => 'application/json', 'Accept' => 'application/json'], 20, 'json', ['payment.zarinpal.com', 'sandbox.zarinpal.com']);
        $status = (int) ($r['status'] ?? 0);
        $data = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
        $code = (int) ($data['code'] ?? 0);
        $authority = is_string($data['authority'] ?? null) && preg_match(self::AUTHORITY, $data['authority']) === 1 ? $data['authority'] : null;
        if ($status >= 200 && $status < 300 && $code === 100 && $authority !== null) {
            return ['started' => true, 'authority' => $authority, 'payment_url' => $this->base() . '/pg/StartPay/' . $authority, 'code' => $code, 'message' => (string) ($data['message'] ?? 'OK')];
        }
        return ['started' => false, 'authority' => null, 'payment_url' => null, 'code' => $code, 'message' => $this->errorMessage($r, $code, $status)];
    }

    /**
     * Verify a returned payment. Code 101 means "already verified" and is a
     * success for a retried callback.
     *
     * @return array{verified:bool,code:int,ref_id:?string,card_pan:?string,message:string}
     */
    public function verify(array $b): array
    {
        if (!$this->configured()) throw new ProviderException('zarinpal_not_configured', 503);
        $authority = trim((string) ($b['authority'] ?? ''));
        $amount = filter_var($b['amount_rial'] ?? null, FILTER_VALIDATE_INT);
        if (preg_match(self::AUTHORITY, $authority) !== 1) throw new \InvalidArgumentException('invalid_zarinpal_authority');
        if ($amount === false || $amount < 1000) throw new \InvalidArgumentException('invalid_zarinpal_amount');

        $r = $this->http->request('POST', $this->base() . '/pg/v4/payment/verify.json', [
            'merchant_id' => trim(Config::get('INTEGRATIONS_ZARINPAL_MERCHANT_ID')),
            'amount' => $amount,
            'authority' => $authority,
        ], ['Content-Type' => 'application/json', 'Accept' => 'application/json'], 20, 'json', ['payment.zarinpal.com', 'sandbox.zarinpal.com']);
        $status = (int) ($r['status'] ?? 0);
        $data = is_array($r['data']['data'] ?? null) ? $r['data']['data'] : [];
        $code = (int) ($data['code'] ?? 0);
        $verified = $status >= 200 && $status < 300 && in_array($code, [100, 101], true);
        $ref = $data['ref_id'] ?? null;
        return [
            'verified' => $verified,
            'code' => $code,
            'ref_id' => is_scalar($ref) && (string) $ref !== '' ? (string) $ref : null,
            'card_pan' => is_string($data['card_pan'] ?? null) ? preg_replace('/[^0-9*]/', '', $data['card_pan']) : null,
            'message' => $verified ? (string) ($data['message'] ?? 'OK') : $this->errorMessage($r, $code, $status),
        ];
    }

    /** The callback must be an absolute https URL on this project's hosts; no open redirects. */
    private function callback(mixed $value): string
    {
        $url = trim((string) $value);
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (!is_array($parts) || strtolower((string) ($parts['scheme'] ?? '')) !== 'https'
            || !preg_match('/^(?:[a-z0-9-]+\\.)*noeel\\.ir$/D', $host)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])) {
            throw new \InvalidArgumentException('invalid_zarinpal_callback');
        }
        return $url;
    }

    private function errorMessage(array $r, int $code, int $status): string
    {
        $errors = is_array($r['data']['errors'] ?? null) ? $r['data']['errors'] : [];
        $message = trim((string) ($errors['message'] ?? ''));
        $errorCode = $errors['code'] ?? null;
        if ($message !== '') return $message;
        if (is_scalar($errorCode) && (string) $errorCode !== '') return 'line ' . (string) $errorCode;
        if ($code > 0) return 'کد ' . $code;
        return $status > 0 ? 'خطای ارتباط با درگاه (' . $status . ')' : 'ارتباط با درگاه برقرار نشد.';
    }
}
