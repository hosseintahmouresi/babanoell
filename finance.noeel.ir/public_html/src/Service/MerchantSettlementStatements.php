<?php
declare(strict_types=1);

namespace Babanoell\Finance\Service;

use Babanoell\Finance\Http\LoansClient;
use Babanoell\Finance\Http\PartnersClient;
use Babanoell\Finance\Repository\PdoFinanceRepository;
use Babanoell\Finance\Security\Principal;

final class MerchantSettlementStatements
{
    public function __construct(
        private readonly PdoFinanceRepository $repository,
        private readonly PartnersClient $partners,
        private readonly LoansClient $loans,
    ) {}

    public function list(Principal $actor, string $bearer, int $page): array
    {
        $merchant = $this->activeMerchant($actor, $bearer);
        return ['merchant_name'=>$merchant['name']]
            + $this->repository->merchantStatementCycles($merchant['id'], max(1, min(10000, $page)), 20);
    }

    public function detail(Principal $actor, string $bearer, string $cycleId, int $page): array
    {
        $merchant = $this->activeMerchant($actor, $bearer);
        $statement = $this->repository->merchantStatementCycle($merchant['id'], $cycleId, max(1, min(10000, $page)), 10);
        if ($statement === null) {
            throw new MerchantCycleException(404, 'merchant_statement_not_found', 'سیکل تسویه پیدا نشد.');
        }

        $items = [];
        foreach ($statement['items'] as $item) {
            $requestId = $item['request_id'];
            if (!is_string($requestId) || !preg_match('/^[a-f0-9]{26}$/D', $requestId)
                || in_array($requestId, $actor->ids('loan_request', 'deny'), true)) continue;
            // A historical cycle can contain a stale case link. Ask the Loans owner
            // with the actor bearer before exposing any case-level information.
            $reply = $this->loans->request($requestId, $bearer);
            if (in_array($reply->status, [403, 404], true)) continue;
            if (!$reply->ok() || !is_array($reply->json['data']['request'] ?? null)) {
                throw new MerchantCycleException(503, 'loans_unavailable', 'جزئیات پرونده‌ها از سرویس تسهیلات در دسترس نیست.');
            }
            $case = $reply->json['data']['request'];
            if (($case['id'] ?? null) !== $requestId || ($case['merchant_id'] ?? null) !== $merchant['id']) continue;
            $items[] = [
                'request_no'=>(string) ($case['request_no'] ?? ''),
                'requested_amount'=>$case['requested_amount'] ?? null,
                'facility_amount'=>$case['facility_amount'] ?? $case['requested_amount'] ?? null,
                'installment_interval'=>$case['installment_interval'] ?? null,
                'wallet_charge'=>$case['wallet_charge'] ?? null,
                'merchant_amount'=>$item['merchant_amount'],
            ];
        }
        $statement['items'] = $items;
        return ['merchant_name'=>$merchant['name']] + $statement;
    }

    private function activeMerchant(Principal $actor, string $bearer): array
    {
        if (!in_array('acceptor', $actor->roles, true) || array_intersect(['admin','super_admin'], $actor->roles) !== []
            || $actor->ids('global', 'deny') !== [] || trim($bearer) === '') {
            throw new MerchantCycleException(403, 'merchant_statement_denied', 'دسترسی به گزارش تسویهٔ پذیرنده مجاز نیست.');
        }
        $response = $this->partners->myMerchant($bearer);
        if (in_array($response->status, [401, 403], true)) {
            throw new MerchantCycleException(403, 'merchant_statement_denied', 'دسترسی به گزارش تسویهٔ پذیرنده مجاز نیست.');
        }
        if (!$response->ok() || !is_array($response->json['data'] ?? null)
            || !array_key_exists('merchant', $response->json['data'])) {
            throw new MerchantCycleException(503, 'partners_unavailable', 'وضعیت عضویت پذیرنده در دسترس نیست.');
        }
        $merchant = $response->json['data']['merchant'];
        $merchantId = $merchant['id'] ?? null;
        if (!is_array($merchant) || !is_string($merchantId) || !preg_match('/^[a-f0-9]{26}$/D', $merchantId)
            || ($merchant['status'] ?? null) !== 'active' || in_array($merchantId, $actor->ids('merchant', 'deny'), true)) {
            throw new MerchantCycleException(403, 'merchant_membership_required', 'برای مشاهدهٔ تسویه، عضویت فعال پذیرنده لازم است.');
        }
        return ['id'=>$merchantId, 'name'=>is_string($merchant['name'] ?? null) ? $merchant['name'] : ''];
    }
}
