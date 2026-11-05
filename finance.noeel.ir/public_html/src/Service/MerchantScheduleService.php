<?php

declare(strict_types=1);

namespace Babanoell\Finance\Service;

use Babanoell\Finance\Domain\FinanceRules;
use Babanoell\Finance\Http\IdempotencyKey;
use Babanoell\Finance\Http\LoansClient;
use Babanoell\Finance\Http\PartnersClient;
use Babanoell\Finance\Repository\PdoFinanceRepository;
use Babanoell\Finance\Support\Json;
use Babanoell\Finance\Support\PersianDate;
use InvalidArgumentException;
use PDOException;
use RuntimeException;

final class MerchantScheduleService
{
    public function __construct(
        private readonly PdoFinanceRepository $repository,
        private readonly LoansClient $loans,
        private readonly PartnersClient $partners,
    ) {}

    public function candidates(string $bearer, array $query): array
    {
        $merchant = self::text($query, 'merchant_id');
        if ($merchant !== '') $merchant = FinanceRules::id($merchant, 'شناسه پذیرنده');
        $page = self::pageNumber($query, 'page', 1, 10000);
        $perPage = self::pageNumber($query, 'per_page', 25, 50);
        $reply = $this->loans->grantedRequests($bearer, $page, $perPage, $merchant === '' ? null : $merchant, 'schedule');
        if (!$reply->ok()) $this->remoteError($reply->status, 'loans');
        $data = $reply->json['data'] ?? [];
        if (!is_array($data['items'] ?? null) || !is_numeric($data['total'] ?? null)) {
            throw new MerchantCycleException(503, 'loans_response_invalid', 'پاسخ پرونده‌های تسهیلات معتبر نیست.');
        }
        $cases = [];
        foreach ($data['items'] as $case) {
            if (!is_array($case) || !self::eligibleLoan($case) || ($merchant !== '' && $case['merchant_id'] !== $merchant)) continue;
            $cases[$case['id']] = $case;
        }
        $states = $this->repository->merchantScheduleStates(array_keys($cases));
        $names = [];
        $items = [];
        foreach ($cases as $id=>$case) {
            $merchantId = $case['merchant_id'];
            if (!PdoFinanceRepository::merchantScheduleEligible($states[$id] ?? null, $merchantId)) continue;
            $names[$merchantId] ??= $this->merchantName($merchantId, $bearer) ?? $merchantId;
            $items[] = ['request_id'=>$id, 'request_no'=>(string) ($case['request_no'] ?? ''), 'applicant_name'=>(string) ($case['full_name'] ?? ''),
                'merchant_id'=>$merchantId, 'merchant_name'=>$names[$merchantId], 'plan_name'=>(string) ($case['plan_name'] ?? ''),
                'facility_amount'=>$case['facility_amount'] ?? $case['requested_amount'] ?? null];
        }
        return ['items'=>$items, 'page'=>$page, 'per_page'=>$perPage, 'has_next'=>$page * $perPage < (int) $data['total']];
    }

    public function create(string $actor, string $bearer, array $body, string $key): array
    {
        $actor = FinanceRules::id($actor, 'شناسه کارشناس');
        $key = IdempotencyKey::normalize($key);
        if ($key === '') throw new InvalidArgumentException('کلید یکتای عملیات الزامی است.');
        $date = self::date(self::text($body, 'settlement_date'));
        $values = $body['request_ids'] ?? null;
        if (!is_array($values) || !array_is_list($values)) throw new InvalidArgumentException('فهرست پرونده‌ها معتبر نیست.');
        $ids = BankCycleService::normalizeRequestIds($values);
        $fingerprint = hash('sha256', Json::encode([$date, $ids]));
        $prior = $this->repository->merchantScheduleReplay($key, $actor, $fingerprint);
        if ($prior !== null) return ['schedule'=>$this->retry($prior, $actor, $bearer), 'replayed'=>true];

        $items = [];
        try {
            foreach ($ids as $id) {
                $case = $this->readCase($id, $bearer);
                if (!self::eligibleLoan($case)) {
                    throw new MerchantCycleException(409, 'merchant_schedule_ineligible', 'فقط پروندهٔ اعطاشدهٔ بدون تاریخ و بدون سیکل قابل زمان‌بندی است.');
                }
                $merchant = $case['merchant_id'];
                $items[] = ['request_id'=>$id, 'merchant_id'=>$merchant];
            }
            $result = $this->repository->createMerchantSchedule($items, $date, $actor, $key, $fingerprint);
        } catch (RuntimeException $error) {
            if (($error instanceof MerchantCycleException && $error->httpStatus === 409) || $error->getMessage() === 'idempotency_conflict'
                || ($error instanceof PDOException && in_array((int) ($error->errorInfo[1] ?? 0), [1062,1205,1213], true))) {
                $prior = $this->repository->merchantScheduleReplay($key, $actor, $fingerprint);
                if ($prior !== null) return ['schedule'=>$this->retry($prior, $actor, $bearer), 'replayed'=>true];
                if ($error instanceof PDOException) {
                    throw new MerchantCycleException(409,'merchant_schedule_state_changed','تسویه هم‌زمان تغییر کرد. پرونده‌ها را بررسی کنید و دوباره تلاش کنید.');
                }
            }
            throw $error;
        }
        if ($result['replayed']) return ['schedule'=>$this->retry($result['schedule_id'], $actor, $bearer), 'replayed'=>true];
        return ['schedule'=>$this->project($this->readSchedule($result['schedule_id']), $actor), 'replayed'=>false];
    }

    public function get(string $id, string $bearer): array
    {
        return $this->summary($this->authorizedSchedule($id, $bearer));
    }

    public function retry(string $id, string $actor, string $bearer): array
    {
        return $this->project($this->authorizedSchedule($id, $bearer), $actor);
    }

    private function authorizedSchedule(string $id, string $bearer): array
    {
        $schedule = $this->readSchedule($id);
        foreach ($schedule['items'] as $item) $this->readCase($item['request_id'], $bearer);
        return $schedule;
    }

    private function readSchedule(string $id): array
    {
        $schedule = $this->repository->merchantSchedule($id);
        if ($schedule === null) throw new MerchantCycleException(404, 'merchant_schedule_not_found', 'عملیات تعیین تاریخ تسویه پیدا نشد.');
        return $schedule;
    }

    private function project(array $schedule, string $actor): array
    {
        if ($schedule['projection_status'] === 'pending') {
            $reply = $this->loans->syncMerchantScheduleProjection($schedule['id'], $schedule['actor_user_id'], $schedule['settlement_date'], $schedule['items']);
            $projection = $reply->json['data']['projection'] ?? null;
            if ($reply->ok() && ($projection['schedule_id'] ?? null) === $schedule['id'] && ($projection['projected_count'] ?? null) === $schedule['item_count']) {
                $this->repository->markMerchantScheduleProjected($schedule['id'], $actor, $schedule['item_count']);
                $schedule['projection_status'] = 'synced';
            }
        }
        return $this->summary($schedule);
    }

    private function summary(array $schedule): array
    {
        return array_intersect_key($schedule, array_flip(['id','settlement_date','item_count','projection_status']));
    }

    private static function pageNumber(array $input, string $key, int $default, int $maximum): int
    {
        $value = $input[$key] ?? $default;
        if (!is_int($value) && (!is_string($value) || !preg_match('/^[0-9]+$/D', $value))) {
            throw new InvalidArgumentException('شماره یا اندازهٔ صفحه معتبر نیست.');
        }
        return max(1, min($maximum, (int) $value));
    }

    private static function eligibleLoan(array $case): bool
    {
        $status = $case['settlement_status'] ?? '';
        return ($case['status'] ?? '') === 'granted' && self::isId($case['id'] ?? null) && self::isId($case['merchant_id'] ?? null)
            && in_array($status, ['awaiting_date','not_started'], true) && in_array($case['settlement_cycle_id'] ?? null, [null,''], true)
            && in_array($case['settlement_date'] ?? null, [null,'','0000-00-00','0000-00-00 00:00:00','0000-00-00 00:00:00.000000'], true);
    }

    private function readCase(string $id, string $bearer): array
    {
        $reply = $this->loans->request($id, $bearer);
        if (!$reply->ok()) $this->remoteError($reply->status, 'loans');
        $case = $reply->json['data']['request'] ?? null;
        if (!is_array($case) || ($case['id'] ?? null) !== $id) throw new MerchantCycleException(503, 'loans_response_invalid', 'پاسخ پروندهٔ تسهیلات معتبر نیست.');
        return $case;
    }

    private function merchantName(string $id, string $bearer): ?string
    {
        $reply = $this->partners->merchant($id, $bearer);
        if (!$reply->ok()) return null;
        $merchant = $reply->json['data']['merchant'] ?? null;
        $name = $merchant['name'] ?? null;
        return ($merchant['id'] ?? null) === $id && is_string($name) && trim($name) !== '' ? $name : null;
    }

    private function remoteError(int $status, string $service): never
    {
        if (in_array($status, [401,403], true)) throw new MerchantCycleException(403, 'merchant_schedule_access_denied', 'دسترسی به پرونده یا پذیرنده مجاز نیست.');
        if ($status === 404) throw new MerchantCycleException(404, 'merchant_schedule_record_missing', 'پرونده یا پذیرنده پیدا نشد.');
        throw new MerchantCycleException(503, $service.'_unavailable', 'سرویس مرجع برای بررسی تسویه در دسترس نیست.');
    }

    private static function date(string $value): string
    {
        $value = PersianDate::normalize($value);
        if (preg_match('#^1[34][0-9]{2}([/-])[0-9]{1,2}\1[0-9]{1,2}$#D', $value)) $value = PersianDate::jalaliToIso($value);
        $value = MerchantCycleService::date($value);
        if ($value < '1000-01-01') throw new InvalidArgumentException('تاریخ تسویه خارج از محدوده است.');
        return $value;
    }

    private static function isId(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{26}$/D', $value) === 1;
    }

    private static function text(array $input, string $name): string
    {
        $value = $input[$name] ?? '';
        if (!is_string($value)) throw new InvalidArgumentException('قالب پارامتر تسویه معتبر نیست.');
        return trim($value);
    }
}
