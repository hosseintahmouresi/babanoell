<?php

declare(strict_types=1);

namespace Babanoell\Finance\Service;

use Babanoell\Finance\Domain\CycleIntegrity;
use Babanoell\Finance\Domain\FinanceRules;
use Babanoell\Finance\Http\LoansClient;
use Babanoell\Finance\Http\PartnersClient;
use Babanoell\Finance\Repository\PdoFinanceRepository;
use Babanoell\Finance\Support\Json;
use InvalidArgumentException;

final class MerchantCycleService
{
    public function __construct(
        private readonly PdoFinanceRepository $repo,
        private readonly LoansClient $loans,
        private readonly PartnersClient $partners,
    ) {}

    public function candidates(string $bearer, array $query): array
    {
        $merchant = self::string($query, 'merchant_id');
        $date = self::string($query, 'settlement_date');
        if ($merchant !== '') $merchant = FinanceRules::id($merchant, 'شناسه پذیرنده');
        if ($date !== '') $date = self::date($date);
        $page = max(1, min(10000, (int) self::string($query, 'page')));
        $size = self::string($query, 'per_page');
        $perPage = $size === '' ? 25 : max(1, min(50, (int) $size));
        $reply = $this->loans->grantedRequests($bearer, $page, $perPage, $merchant !== '' ? $merchant : null, 'ready');
        if (!$reply->ok()) $this->remoteError($reply->status, 'loans');
        $data = $reply->json['data'] ?? null;
        if (!is_array($data['items'] ?? null) || !is_numeric($data['total'] ?? null)) throw new MerchantCycleException(503, 'loans_response_invalid', 'پاسخ پرونده‌های تسهیلات معتبر نیست.');
        $cases = [];
        foreach ($data['items'] as $case) {
            $id = is_array($case) ? ($case['id'] ?? null) : null;
            if (is_string($id) && preg_match('/^[a-f0-9]{26}$/D', $id)) $cases[$id] = $case;
        }
        $states = $this->repo->bulkReadyMerchantStates(array_keys($cases));
        $items = $groups = $merchantNames = [];
        foreach ($cases as $id => $case) {
            $state = $states[$id] ?? null;
            if ($state === null || ($date !== '' && $state['settlement_date'] !== $date)
                || ($merchant !== '' && $state['merchant_id'] !== $merchant)
                || !self::matchesLoan($case, $state['merchant_id'], $state['settlement_date'])) continue;
            try {
                $deposit = $case['leasing_deposit_amount'] ?? null;
                if (($case['plan_type'] ?? null) !== 'market' && (!is_numeric($deposit) || $deposit <= 0)
                    && !isset($case['calculation_result']['netLeasingPayment'])) {
                    $case = $this->readCase($id, $bearer);
                    if (!self::matchesLoan($case, $state['merchant_id'], $state['settlement_date'])) continue;
                }
                $item = self::item($case, $state['merchant_id'], $state['settlement_date']);
                $mid = $item['merchant_id'];
                $merchantNames[$mid] ??= $this->merchant($mid, $bearer);
            } catch (InvalidArgumentException) {
                continue;
            } catch (MerchantCycleException $e) {
                if (in_array($e->httpStatus, [403,404], true)) continue;
                throw $e;
            }
            $item['merchant_name'] = $merchantNames[$mid];
            $items[] = $item;
            $groupKey = $mid.'|'.$item['settlement_date'];
            if (!isset($groups[$groupKey])) $groups[$groupKey] = ['merchant_id'=>$mid, 'merchant_name'=>$merchantNames[$mid], 'settlement_date'=>$item['settlement_date'], 'items'=>[]];
            $groups[$groupKey]['items'][] = $item;
        }
        foreach ($groups as &$group) {
            $group['item_count'] = count($group['items']);
            $group['totals'] = self::totals($group['items']);
        }
        unset($group);
        usort($groups, static fn(array $a, array $b): int => [$a['settlement_date'], $a['merchant_name'], $a['merchant_id']] <=> [$b['settlement_date'], $b['merchant_name'], $b['merchant_id']]);
        $total = max(0, (int) $data['total']);
        return ['items'=>$items, 'groups'=>$groups, 'page'=>$page, 'per_page'=>$perPage, 'has_next'=>$page * $perPage < $total,
            'pagination'=>['page'=>$page, 'per_page'=>$perPage, 'total'=>$total, 'total_pages'=>(int) ceil($total / $perPage)]];
    }

    public function preview(string $bearer, array $body, ?array &$versions = null): array
    {
        $versions = [];
        [$merchant, $date, $ids] = self::selection($body);
        $name = $this->merchant($merchant, $bearer);
        $items = [];
        $states = $this->repo->bulkReadyMerchantStates($ids);
        $snapshots = [];
        foreach ($ids as $id) {
            $case = $this->readCase($id, $bearer);
            $state = $states[$id] ?? null;
            if ($state === null || $state['merchant_id'] !== $merchant || $state['settlement_date'] !== $date || !self::matchesLoan($case, $merchant, $date)) {
                throw new MerchantCycleException(409, 'merchant_cycle_ineligible', 'همهٔ پرونده‌ها باید اعطاشده و در انتظار تسویه برای همین پذیرنده و تاریخ باشند.');
            }
            $item = self::item($case, $merchant, $date);
            $items[] = $item;
            $versions[$id] = (int) $state['row_version'];
            $snapshots[] = [$id, (int) $state['row_version'], $item['facility_amount'], $item['leasing_amount'], $item['merchant_amount']];
        }
        $totals = self::totals($items);
        CycleIntegrity::validateItem($totals['settlement_amount'], $totals['leasing_amount'], $totals['merchant_amount']);
        $hash = hash('sha256', Json::encode([$merchant, $date, $snapshots]));
        return ['merchant_id'=>$merchant, 'merchant_name'=>$name, 'settlement_date'=>$date, 'items'=>$items,
            'item_count'=>count($ids), 'totals'=>$totals, 'preview_hash'=>$hash];
    }

    /** @return array{cycle:array,replayed:bool} */
    public function create(string $actor, string $bearer, array $body, string $key): array
    {
        [$merchant, $date, $ids] = self::selection($body);
        $description = self::string($body, 'description');
        $previewHash = self::string($body, 'preview_hash');
        if (mb_strlen($description) > 5000 || !preg_match('/^[a-f0-9]{64}$/D', $previewHash)) throw new InvalidArgumentException('پیش‌نمایش معتبر و توضیح حداکثر ۵۰۰۰ کاراکتری لازم است.');
        $fingerprint = hash('sha256', Json::encode([$merchant, $date, $ids, $description, $previewHash]));
        $previous = $this->repo->bulkMerchantReplay($key, $actor, $fingerprint);
        if ($previous !== null) return ['cycle'=>$this->project($previous, $actor), 'replayed'=>true];
        try {
            $preview = $this->preview($bearer, $body, $versions);
        } catch (MerchantCycleException $e) {
            if ($e->httpStatus === 409 && ($previous = $this->repo->bulkMerchantReplay($key, $actor, $fingerprint)) !== null) {
                return ['cycle'=>$this->project($previous, $actor), 'replayed'=>true];
            }
            throw $e;
        }
        if (!hash_equals($previewHash, $preview['preview_hash'])) throw new MerchantCycleException(409, 'merchant_cycle_preview_changed', 'اطلاعات تسویه تغییر کرده است. پیش‌نمایش را دوباره دریافت کنید.');
        $result = $this->repo->createBulkMerchantCycle($preview, $versions, $description, $actor, $key, $fingerprint);
        return ['cycle'=>$this->project($result['cycle_id'], $actor), 'replayed'=>$result['replayed']];
    }

    public function retry(string $cycleId, string $actor): array
    {
        return $this->project($cycleId, $actor);
    }

    private function project(string $cycleId, string $actor): array
    {
        $cycle = $this->repo->bulkMerchantCycle($cycleId);
        if ($cycle === null) throw new MerchantCycleException(404, 'merchant_bulk_cycle_not_found', 'سیکل گروهی پذیرنده پیدا نشد.');
        if ($cycle['projection_status'] === 'synced') return $cycle;
        $ids = array_column($cycle['items'], 'request_id');
        sort($ids, SORT_STRING);
        $reply = $this->loans->syncMerchantCycleProjection($cycleId, $actor, (string) $cycle['merchant_id'], (string) $cycle['settlement_date'], $ids);
        $projection = $reply->json['data']['projection'] ?? null;
        if ($reply->ok() && ($projection['cycle_id'] ?? null) === $cycleId && ($projection['projected_count'] ?? null) === count($ids)) {
            $this->repo->event('settlement_cycle.bulk_projected', 'settlement_cycle', $cycleId, $actor, ['item_count'=>count($ids)]);
            $cycle['projection_status'] = 'synced';
        }
        return $cycle;
    }

    public static function date(string $value): string
    {
        if (!preg_match('/^([0-9]{4})-([0-9]{2})-([0-9]{2})$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) throw new InvalidArgumentException('تاریخ تسویه باید به صورت YYYY-MM-DD معتبر باشد.');
        return $value;
    }

    private static function selection(array $body): array
    {
        $merchant = FinanceRules::id(self::string($body, 'merchant_id'), 'شناسه پذیرنده');
        $date = self::date(self::string($body, 'settlement_date'));
        $values = $body['request_ids'] ?? null;
        if (!is_array($values) || !array_is_list($values) || count($values) < 1 || count($values) > 100) throw new InvalidArgumentException('از ۱ تا ۱۰۰ پرونده انتخاب کنید.');
        $ids = [];
        foreach ($values as $value) {
            if (!is_string($value)) throw new InvalidArgumentException('شناسه پرونده معتبر نیست.');
            $id = FinanceRules::id($value, 'شناسه پرونده');
            if (isset($ids[$id])) throw new InvalidArgumentException('پروندهٔ تکراری در درخواست وجود دارد.');
            $ids[$id] = true;
        }
        $ids = array_keys($ids);
        sort($ids, SORT_STRING);
        return [$merchant, $date, $ids];
    }

    private static function string(array $input, string $key): string
    {
        $value = $input[$key] ?? '';
        if (!is_string($value)) throw new InvalidArgumentException('قالب پارامتر تسویه معتبر نیست.');
        return trim($value);
    }

    private function readCase(string $id, string $bearer): array
    {
        $reply = $this->loans->request($id, $bearer);
        if (!$reply->ok()) $this->remoteError($reply->status, 'loans');
        $case = $reply->json['data']['request'] ?? null;
        if (!is_array($case) || ($case['id'] ?? null) !== $id) throw new MerchantCycleException(503, 'loans_response_invalid', 'پاسخ پروندهٔ تسهیلات معتبر نیست.');
        return $case;
    }

    private function merchant(string $id, string $bearer): string
    {
        $reply = $this->partners->merchant($id, $bearer);
        if (!$reply->ok()) $this->remoteError($reply->status, 'partners');
        $merchant = $reply->json['data']['merchant'] ?? null;
        if (!is_array($merchant) || ($merchant['id'] ?? null) !== $id) throw new MerchantCycleException(503, 'partners_response_invalid', 'پاسخ سرویس پذیرنده معتبر نیست.');
        return (string) ($merchant['name'] ?? '');
    }

    private function remoteError(int $status, string $service): never
    {
        if ($status === 401 || $status === 403) throw new MerchantCycleException(403, 'merchant_cycle_access_denied', 'دسترسی به پرونده یا پذیرنده مجاز نیست.');
        if ($status === 404) throw new MerchantCycleException(404, 'merchant_cycle_record_missing', 'پرونده یا پذیرنده پیدا نشد.');
        throw new MerchantCycleException(503, $service.'_unavailable', 'سرویس مرجع برای بررسی تسویه در دسترس نیست.');
    }

    public static function matchesLoan(array $case, string $merchant, string $date): bool
    {
        return ($case['status'] ?? '') === 'granted' && ($case['merchant_id'] ?? '') === $merchant
            && ($case['settlement_status'] ?? '') === 'pending' && empty($case['settlement_cycle_id'])
            && substr((string) ($case['settlement_date'] ?? ''), 0, 10) === $date;
    }

    /** Money follows the reference display helpers and the frozen Loans calculation. */
    public static function item(array $case, string $merchant, string $date): array
    {
        $positive = static function (mixed $value): ?int {
            if ($value === null || $value === '') return null;
            return CycleIntegrity::cents($value) ?: null;
        };
        $facility = $positive($case['facility_amount'] ?? null) ?? $positive($case['requested_amount'] ?? null);
        $acceptor = $positive($case['final_settlement_amount'] ?? null) ?? $positive($case['acceptor_payment_amount'] ?? null);
        $leasing = $positive($case['leasing_deposit_amount'] ?? null);
        if ($leasing === null) {
            if (($case['plan_type'] ?? '') === 'market') $leasing = 0;
            elseif (($case['plan_type'] ?? '') === 'leasing') $leasing = $positive($case['calculation_result']['netLeasingPayment'] ?? null);
        }
        if ($facility === null || $acceptor === null || $leasing === null) throw new InvalidArgumentException('مبالغ معتبر تسویهٔ پرونده در سرویس تسهیلات کامل نیست.');
        $total = $acceptor + $leasing;
        CycleIntegrity::validateItem(self::money($total), self::money($leasing), self::money($acceptor));
        return ['request_id'=>(string) $case['id'], 'request_no'=>(string) ($case['request_no'] ?? ''),
            'applicant_name'=>(string) ($case['full_name'] ?? ''), 'plan_name'=>(string) ($case['plan_name'] ?? ''),
            'installment_count'=>(int) ($case['installment_count'] ?? 0), 'merchant_id'=>$merchant,'settlement_date'=>$date,
            'facility_amount'=>self::money($facility),'leasing_amount'=>self::money($leasing),'merchant_amount'=>self::money($acceptor),'settlement_amount'=>self::money($total)];
    }

    private static function totals(array $items): array
    {
        $totals = array_fill_keys(['facility_amount','settlement_amount','leasing_amount','merchant_amount'], 0);
        foreach ($items as $item) foreach ($totals as $field => $sum) $totals[$field] = $sum + CycleIntegrity::cents($item[$field]);
        return array_map(self::money(...), $totals);
    }

    private static function money(int $cents): string
    {
        return intdiv($cents, 100).'.'.str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }
}
