<?php
declare(strict_types=1);

namespace Babanoell\Loans\Domain;

use InvalidArgumentException;

final class InvoiceAmendment
{
    public const EVENT = 'request.invoice.amended';
    public const MAX_ITEMS = 100;

    public static function allowedActor(array $case, string $actor, bool $admin, bool $bank): bool
    {
        return $admin || ($bank && $actor !== '' && ($case['assigned_bank_user_id'] ?? null) === $actor);
    }

    public static function granted(array $case): bool
    {
        return ($case['status'] ?? null) === 'granted' || !empty($case['granted_at']);
    }

    /** A previous signed revision still freezes the invoice, even if the latest revision is unsigned. */
    public static function signedContract(string $caseId, mixed $items): bool
    {
        if (!is_array($items) || !array_is_list($items)) throw new \UnexpectedValueException('Invalid Partners contract list.');
        $signed = false;
        foreach ($items as $contract) {
            if (!is_array($contract) || ($contract['subject_type'] ?? null) !== 'loan_request'
                || ($contract['subject_id'] ?? null) !== $caseId
                || !in_array($contract['status'] ?? null, ['pending','sent','viewed','otp_verified','signed','expired','cancelled','legacy_imported'], true)) {
                throw new \UnexpectedValueException('Invalid Partners contract subject.');
            }
            $signed = $signed || in_array($contract['status'], ['signed','legacy_imported'], true) || !empty($contract['signed_at']);
        }
        return $signed;
    }

    public static function expectedVersion(mixed $value): int
    {
        if ((!is_string($value) && !is_int($value)) || !preg_match('/^[1-9][0-9]*$/D', (string) $value)
            || ($number = filter_var($value, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]])) === false) {
            throw new InvalidArgumentException('نسخهٔ مشاهده‌شدهٔ پرونده معتبر نیست.');
        }
        return $number;
    }

    /** @return array{items:list<array<string,mixed>>,total:string} */
    public static function normalize(mixed $items): array
    {
        if (!is_array($items) || !array_is_list($items) || count($items) < 1 || count($items) > self::MAX_ITEMS) {
            throw new InvalidArgumentException('فاکتور باید یک تا ۱۰۰ قلم داشته باشد.');
        }
        $normalized = [];
        $totalMinor = '0';
        foreach ($items as $item) {
            if (!is_array($item)) throw new InvalidArgumentException('اطلاعات یکی از اقلام فاکتور معتبر نیست.');
            $quantity = self::quantity($item['order_qty'] ?? $item['quantity'] ?? $item['qty'] ?? null, true);
            $sent = self::quantity(($item['sent_qty'] ?? '') === '' ? 0 : $item['sent_qty'], false);
            $returned = self::quantity(($item['returned_qty'] ?? '') === '' ? 0 : $item['returned_qty'], false);
            $priceMinor = self::price($item['unit_price'] ?? $item['price'] ?? null);
            $lineMinor = self::multiply($priceMinor, $quantity);
            $totalMinor = self::add($totalMinor, $lineMinor);
            $normalized[] = [
                'code'=>self::text($item['code'] ?? '', 120),
                'description'=>self::text($item['description'] ?? '', 500),
                'quantity'=>$quantity, 'order_qty'=>$quantity, 'sent_qty'=>$sent, 'returned_qty'=>$returned,
                'unit'=>self::text($item['unit'] ?? '', 80),
                'unit_price'=>self::decimal($priceMinor), 'total_price'=>self::decimal($lineMinor),
            ];
        }
        return ['items'=>$normalized,'total'=>self::decimal($totalMinor)];
    }

    private static function text(mixed $value, int $max): string
    {
        if (!is_string($value) || preg_match('//u', $value) !== 1) throw new InvalidArgumentException('متن قلم فاکتور معتبر نیست.');
        $value = trim(preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', strip_tags($value)) ?? '');
        if (mb_strlen($value, 'UTF-8') > $max) throw new InvalidArgumentException('متن یکی از اقلام فاکتور طولانی است.');
        return $value;
    }

    private static function quantity(mixed $value, bool $positive): int
    {
        $number = self::number($value);
        if (!preg_match('/^[0-9]{1,9}$/D', $number) || ($positive && (int) $number === 0)) {
            throw new InvalidArgumentException('تعداد اقلام باید عدد صحیح معتبر باشد.');
        }
        return (int) $number;
    }

    private static function price(mixed $value): string
    {
        $number = self::number($value);
        if (!preg_match('/^(\d+|\d{1,3}(?:,\d{3})+)(?:\.(\d{1,2}))?$/D', $number, $parts)) {
            throw new InvalidArgumentException('قیمت واحد را با حداکثر دو رقم اعشار وارد کنید.');
        }
        return self::normalizeMinor(str_replace(',', '', $parts[1]).str_pad($parts[2] ?? '', 2, '0'));
    }

    private static function number(mixed $number): string
    {
        if (!is_string($number) && !is_int($number)) throw new InvalidArgumentException('مقدار عددی قلم فاکتور معتبر نیست.');
        return strtr(InputValidator::normalizeDigits((string) $number), ['٬'=>',','٫'=>'.']);
    }

    private static function normalizeMinor(string $minor): string
    {
        $minor = ltrim($minor, '0') ?: '0';
        if (strlen($minor) > 20) throw new InvalidArgumentException('جمع مبلغ فاکتور از محدودهٔ معتبر بیشتر است.');
        return $minor;
    }

    private static function decimal(string $minor): string
    {
        $digits = str_pad($minor, 3, '0', STR_PAD_LEFT);
        return substr($digits, 0, -2).'.'.substr($digits, -2);
    }

    private static function multiply(string $minor, int $quantity): string
    {
        $carry = 0;
        $result = '';
        for ($index = strlen($minor) - 1; $index >= 0; $index--) {
            $product = ((int) $minor[$index] * $quantity) + $carry;
            $result = ($product % 10).$result;
            $carry = intdiv($product, 10);
        }
        return self::normalizeMinor($carry.$result);
    }

    private static function add(string $left, string $right): string
    {
        $width = max(strlen($left), strlen($right));
        $left = str_pad($left, $width, '0', STR_PAD_LEFT);
        $right = str_pad($right, $width, '0', STR_PAD_LEFT);
        $carry = 0;
        $result = '';
        for ($index = $width - 1; $index >= 0; $index--) {
            $sum = (int) $left[$index] + (int) $right[$index] + $carry;
            $result = ($sum % 10).$result;
            $carry = intdiv($sum, 10);
        }
        return self::normalizeMinor($carry.$result);
    }
}
