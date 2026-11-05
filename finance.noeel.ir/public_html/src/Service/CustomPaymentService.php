<?php
declare(strict_types=1);
namespace Babanoell\Finance\Service;

use Babanoell\Finance\Http\PaymentGateway;
use Babanoell\Finance\Repository\PdoCustomPaymentRepository;
use InvalidArgumentException;
use RuntimeException;

/**
 * The WordPress "پرداخت دلخواه" page: a visitor enters an arbitrary amount plus
 * name, mobile, e-mail and a note; the gateway returns the payer to a callback
 * which is verified against the stored authority.
 *
 * The record is written before the gateway is contacted, exactly like the
 * reference plugin creates its payment post first.
 */
final class CustomPaymentService
{
    private const MAX_TOMAN = 100000000000;

    public function __construct(
        private readonly PdoCustomPaymentRepository $repo,
        private readonly PaymentGateway $gateway,
        private readonly bool $enabled,
        private readonly int $minToman,
        private readonly int $hourlyPerIp,
        private readonly string $callbackUrl,
        private readonly string $gatewayUrl = 'https://payment.zarinpal.com',
    ) {}

    public static function fromEnvironment(PdoCustomPaymentRepository $repo, PaymentGateway $gateway): self
    {
        return new self(
            $repo,
            $gateway,
            (string) \babanoell_finance_env('FINANCE_CUSTOM_PAYMENTS_ENABLED', '0') === '1',
            max(1, (int) \babanoell_finance_env('FINANCE_CUSTOM_PAYMENTS_MIN_TOMAN', '1000')),
            max(1, (int) \babanoell_finance_env('FINANCE_CUSTOM_PAYMENTS_HOURLY_PER_IP', '10')),
            trim((string) \babanoell_finance_env('FINANCE_CUSTOM_PAYMENTS_CALLBACK_URL', 'https://panel.noeel.ir/pay/callback')),
            rtrim(trim((string) \babanoell_finance_env('FINANCE_CUSTOM_PAYMENTS_GATEWAY_URL', 'https://payment.zarinpal.com')), '/'),
        );
    }

    public function enabled(): bool
    {
        return $this->enabled;
    }

    public function minToman(): int
    {
        return $this->minToman;
    }

    /** @return array{id:string,toman:int,amount_rial:int,status:string} */
    public function create(array $input, string $ip, string $userAgent): array
    {
        if (!$this->enabled) throw new RuntimeException('payments_disabled');
        $toman = self::toman($input['amount'] ?? null);
        if ($toman === null) throw new InvalidArgumentException('مبلغ پرداخت را به تومان و با ارقام وارد کنید.');
        if ($toman < $this->minToman) throw new InvalidArgumentException('حداقل مبلغ پرداخت ' . number_format($this->minToman) . ' تومان است.');
        $name = self::text($input['name'] ?? '', 2, 120);
        if ($name === null) throw new InvalidArgumentException('نام و نام خانوادگی را کامل وارد کنید.');
        $mobile = self::mobile($input['mobile'] ?? '');
        if ($mobile === null) throw new InvalidArgumentException('شماره موبایل باید با فرمت 09xxxxxxxxx باشد.');
        $email = self::text($input['email'] ?? '', 0, 190);
        if ($email === null || ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false)) throw new InvalidArgumentException('نشانی ایمیل معتبر نیست.');
        $description = self::text($input['description'] ?? '', 0, 300) ?? '';
        $ipHash = hash('sha256', ($ip !== '' ? $ip : 'unknown') . '|noel-pay');
        if ($this->repo->countSince($ipHash, gmdate('Y-m-d H:i:s', time() - 3600)) >= $this->hourlyPerIp) throw new RuntimeException('rate_limited');
        $id = bin2hex(random_bytes(13));
        $this->repo->insert([
            'id' => $id, 'amount_rial' => $toman * 10, 'amount_toman' => $toman,
            'payer_name' => $name, 'mobile' => $mobile, 'email' => $email !== '' ? $email : null,
            'description' => $description !== '' ? $description : null, 'gateway' => 'zarinpal',
            'status' => 'pending', 'client_ip_hash' => $ipHash,
            'user_agent' => substr(trim($userAgent), 0, 190), 'created_at' => gmdate('Y-m-d H:i:s'),
        ]);
        return ['id' => $id, 'toman' => $toman, 'amount_rial' => $toman * 10, 'status' => 'pending'];
    }

    /** Contacts the gateway for a stored payment. @return array{ok:bool,paid:bool,redirect_url:?string,message:string} */
    public function start(string $id): array
    {
        if (!$this->enabled) throw new RuntimeException('payments_disabled');
        $payment = $this->require($id);
        if ($payment['status'] === 'paid') return ['ok' => true, 'paid' => true, 'redirect_url' => null, 'message' => 'این پرداخت قبلاً با موفقیت انجام شده است.'];
        if ($payment['status'] === 'redirected' && is_string($payment['authority'] ?? null) && $payment['authority'] !== '') {
            return ['ok' => true, 'paid' => false, 'redirect_url' => $this->payUrl($payment['authority']), 'message' => 'این پرداخت در جریان است.'];
        }
        $response = $this->gateway->zarinpalRequest([
            'order_id' => $id,
            'amount_rial' => (int) $payment['amount_rial'],
            'description' => 'پرداخت دلخواه — ' . $id,
            'callback_url' => $this->callbackUrl . '?order=' . $id,
            'mobile' => (string) $payment['mobile'],
            'email' => (string) ($payment['email'] ?? ''),
        ], $id);
        $now = gmdate('Y-m-d H:i:s');
        if (!$response->ok()) {
            $this->repo->setGatewayState($id, 'failed', null, 'gateway_unavailable', 'ارتباط با درگاه پرداخت برقرار نشد.', $now);
            return ['ok' => false, 'paid' => false, 'redirect_url' => null, 'message' => 'ارتباط با درگاه پرداخت برقرار نشد. دوباره تلاش کنید.'];
        }
        $data = $response->json ?? [];
        $authority = is_string($data['authority'] ?? null) ? $data['authority'] : null;
        if (($data['started'] ?? false) === true && $authority !== null && preg_match('/^[A-Za-z0-9]{20,40}$/D', $authority) === 1) {
            $this->repo->setGatewayState($id, 'redirected', $authority, self::code($data['code'] ?? null), 'در حال انتقال به درگاه پرداخت.', $now);
            return ['ok' => true, 'paid' => false, 'redirect_url' => $this->payUrl($authority), 'message' => 'در حال انتقال به درگاه پرداخت...'];
        }
        $message = trim((string) ($data['message'] ?? ''));
        if ($message === '') $message = 'خطا در اتصال به درگاه پرداخت.';
        $this->repo->setGatewayState($id, 'failed', null, self::code($data['code'] ?? null), self::clip($message), $now);
        return ['ok' => false, 'paid' => false, 'redirect_url' => null, 'message' => $message];
    }

    /** @return array{paid:bool,ref_id:?string,toman:int,message:string} */
    public function verify(string $id, string $authority, string $status): array
    {
        if (!$this->enabled) throw new RuntimeException('payments_disabled');
        $payment = $this->require($id);
        $stored = (string) ($payment['authority'] ?? '');
        if ($stored === '' || !hash_equals($stored, $authority)) throw new InvalidArgumentException('این پرداخت پیدا نشد.');
        $toman = (int) $payment['amount_toman'];
        if ($payment['status'] === 'paid') {
            return ['paid' => true, 'ref_id' => is_string($payment['ref_id'] ?? null) ? $payment['ref_id'] : null, 'toman' => $toman, 'message' => 'پرداخت شما با موفقیت انجام شده است.'];
        }
        $now = gmdate('Y-m-d H:i:s');
        if (strtoupper(trim($status)) !== 'OK') {
            $this->repo->setGatewayState($id, 'failed', $authority, 'canceled', 'پرداخت لغو شد یا ناموفق بود.', $now);
            return ['paid' => false, 'ref_id' => null, 'toman' => $toman, 'message' => 'پرداخت انجام نشد یا توسط شما لغو شد.'];
        }
        $response = $this->gateway->zarinpalVerify(['authority' => $authority, 'amount_rial' => (int) $payment['amount_rial']]);
        if (!$response->ok()) {
            return ['paid' => false, 'ref_id' => null, 'toman' => $toman, 'message' => 'بررسی پرداخت انجام نشد؛ اگر مبلغ کسر شده با پشتیبانی تماس بگیرید.'];
        }
        $data = $response->json ?? [];
        $ref = trim((string) ($data['ref_id'] ?? ''));
        if (($data['verified'] ?? false) === true && $ref !== '') {
            $this->repo->markPaid($id, $ref, self::code($data['code'] ?? null), $now);
            return ['paid' => true, 'ref_id' => $ref, 'toman' => $toman, 'message' => 'پرداخت شما با موفقیت انجام شد. کد رهگیری: ' . $ref];
        }
        $message = trim((string) ($data['message'] ?? ''));
        $this->repo->setGatewayState($id, 'failed', $authority, self::code($data['code'] ?? null), self::clip($message !== '' ? $message : 'تراکنش تأیید نشد.'), $now);
        return ['paid' => false, 'ref_id' => null, 'toman' => $toman, 'message' => 'در انجام تراکنش مشکلی رخ داده است؛ لطفاً دوباره تلاش کنید.'];
    }

    /** @return array<string,mixed> */
    public function detail(string $id): array
    {
        $payment = $this->require($id);
        return [
            'id' => (string) $payment['id'], 'toman' => (int) $payment['amount_toman'], 'status' => (string) $payment['status'],
            'payer_name' => (string) $payment['payer_name'], 'mobile' => (string) $payment['mobile'],
            'ref_id' => is_string($payment['ref_id'] ?? null) ? $payment['ref_id'] : null,
            'message' => is_string($payment['message'] ?? null) ? $payment['message'] : null,
            'created_at' => (string) $payment['created_at'], 'paid_at' => is_string($payment['paid_at'] ?? null) ? $payment['paid_at'] : null,
        ];
    }

    /** @return array{items:array<int,array<string,mixed>>,page:int,per_page:int,total:int} */
    public function listing(int $page, string $status = '', string $query = ''): array
    {
        return $this->repo->paginate(max(1, $page), 25, $status, $query);
    }

    private function payUrl(string $authority): string
    {
        return $this->gatewayUrl . '/pg/StartPay/' . $authority;
    }

    /** @return array<string,mixed> */
    private function require(string $id): array
    {
        if (preg_match('/^[a-f0-9]{26}$/D', $id) !== 1) throw new InvalidArgumentException('این پرداخت پیدا نشد.');
        $payment = $this->repo->find($id);
        if ($payment === null) throw new InvalidArgumentException('این پرداخت پیدا نشد.');
        return $payment;
    }

    private static function toman(mixed $value): ?int
    {
        if (!is_scalar($value)) return null;
        $digits = strtr((string) $value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $digits = preg_replace('/[,\s\x{066C}\x{060C}]/u', '', $digits) ?? '';
        if ($digits === '' || preg_match('/^[0-9]{1,13}$/D', $digits) !== 1) return null;
        $toman = (int) $digits;
        return $toman >= 1 && $toman <= self::MAX_TOMAN ? $toman : null;
    }

    private static function mobile(mixed $value): ?string
    {
        if (!is_scalar($value)) return null;
        $digits = strtr((string) $value, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٠'=>'0','١'=>'1','٢'=>'2','٣'=>'3','٤'=>'4','٥'=>'5','٦'=>'6','٧'=>'7','٨'=>'8','٩'=>'9']);
        $digits = preg_replace('/[\s-]/', '', $digits) ?? '';
        return preg_match('/^09[0-9]{9}$/D', $digits) === 1 ? $digits : null;
    }

    private static function text(mixed $value, int $min, int $max): ?string
    {
        if (!is_scalar($value)) return null;
        $text = trim(preg_replace('/\s+/u', ' ', (string) $value) ?? '');
        if (preg_match('/^.{' . $min . ',' . $max . '}$/us', $text) !== 1) return null;
        return $text;
    }

    private static function code(mixed $value): ?string
    {
        if (!is_scalar($value)) return null;
        $code = trim((string) $value);
        return $code === '' ? null : substr($code, 0, 32);
    }

    private static function clip(string $message): string
    {
        return substr($message, 0, 255);
    }
}
