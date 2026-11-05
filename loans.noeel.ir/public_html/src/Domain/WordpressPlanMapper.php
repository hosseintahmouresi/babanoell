<?php
declare(strict_types=1);
namespace Babanoell\Loans\Domain;

/**
 * Maps a WordPress (`bnd_installment_plans`) record to the payload accepted by
 * `PlanService::create()`. The WordPress plan settings array already uses the
 * platform's setting keys, so only unsupported keys are dropped and the
 * WordPress-only rule fields are translated.
 */
final class WordpressPlanMapper
{
    /** Setting keys the platform understands (see PlanSettingsValidator::LABELS). */
    private const SETTINGS_KEYS = [
        'min_amount',
        'max_amount',
        'supplier_costs_percent',
        'intermediary_deductions_percent',
        'babanovel_deductions_percent',
        'insurance_percent',
        'guarantee_check_percent',
        'acceptor_commission_percent',
        'additional_deductions_percent',
        'acceptor_deductions_amount',
        'vat_percent',
        'min_interval',
        'max_interval',
        'interest_rate',
        'effective_interest_rate',
        'credit_share_percent',
        'other_deductions_amount',
        'fixed_monthly_rate',
        'prepayment_percent',
    ];

    public static function planCode(int $wordpressPlanId): string
    {
        return 'MLR-'.$wordpressPlanId;
    }

    /**
     * @param array<string,mixed> $wordpressPlan one entry of `plans.json`
     * @return array<string,mixed> payload for PlanService::create()
     */
    public static function toPlanInput(array $wordpressPlan): array
    {
        $settings = is_array($wordpressPlan['settings'] ?? null) ? $wordpressPlan['settings'] : [];
        $limits = is_array($wordpressPlan['limits'] ?? null) ? $wordpressPlan['limits'] : [];

        $mapped = [];
        foreach (self::SETTINGS_KEYS as $key) {
            if (!array_key_exists($key, $settings)) continue;
            $value = $settings[$key];
            if ($value === null || $value === '') continue;
            $mapped[$key] = $value;
        }

        $mapped['min_amount'] = self::amount($mapped['min_amount'] ?? 0, $limits['min_amount'] ?? 0);
        $mapped['max_amount'] = self::amount($mapped['max_amount'] ?? 0, $limits['max_amount'] ?? 0);
        $mapped['active_installments'] = self::installments($settings['active_installments'] ?? []);

        $rules = [];
        if (isset($settings['visibility_contexts'])) {
            $rules['visibility_contexts'] = $settings['visibility_contexts'];
        }
        if (isset($settings['contract_signing_mode'])) {
            $rules['contract_mode'] = $settings['contract_signing_mode'];
        }
        if (isset($settings['contract_first_due_rule'])) {
            $rules['contract_first_due_rule'] = $settings['contract_first_due_rule'];
        }
        $rules['requires_bank_validation'] = !empty($settings['requires_bank_validation']);
        $rules['requires_identity_verification'] = !empty($settings['requires_identity_verification']);
        if (!empty($settings['occupation_documents_enabled'])) {
            $rules['occupation_documents_enabled'] = true;
            $map = [];
            foreach ((array) ($settings['required_documents_by_occupation'] ?? []) as $occupation => $documents) {
                $documents = array_values(array_filter((array) $documents, static fn ($code): bool => is_string($code) && $code !== ''));
                if ($documents !== []) $map[(string) $occupation] = $documents;
            }
            $rules['required_documents_by_occupation'] = $map;
        }
        $rules['facility_agreement_contract_enabled'] = true;
        if (trim((string) ($settings['plan_contract_text'] ?? '')) !== '') {
            // The per-plan text is imported as a Documents/Partners contract template.
            $rules['facility_agreement_template_code'] = 'wp_plan_'.(int) ($wordpressPlan['wp_id'] ?? 0).'_facility';
        }
        foreach (['plan_declaration_enabled', 'plan_declaration_text', 'plan_declaration_signature_url'] as $key) {
            if (array_key_exists($key, $settings)) $rules[$key] = $settings[$key];
        }

        return [
            'code' => self::planCode((int) ($wordpressPlan['wp_id'] ?? 0)),
            'name' => trim((string) ($wordpressPlan['name'] ?? '')),
            'type' => strtolower(trim((string) ($wordpressPlan['type'] ?? 'leasing'))),
            'settings' => $mapped,
            'display_fields' => self::displayFields($wordpressPlan['display_fields'] ?? []),
            'required_documents' => array_values(array_filter(
                (array) ($wordpressPlan['required_documents'] ?? []),
                static fn ($code): bool => is_string($code) && $code !== ''
            )),
            'conditions' => trim((string) ($wordpressPlan['settings']['plan_conditions'] ?? '')),
            'rules' => $rules,
            'display_order' => (int) ($wordpressPlan['display_order'] ?? 0),
        ];
    }

    /** @param array<int,string> $fields */
    private static function displayFields(array $fields): array
    {
        $known = ['loanAmount', 'installmentCount', 'numberOfInstallments', 'prepayment', 'totalPayment', 'installmentAmount', 'profit', 'operationCost', 'operationCostPercent', 'operationCostWithVat', 'walletCharge', 'netLeasingPayment', 'acceptorCommission', 'acceptorCommissionWithVat', 'acceptorPayment', 'guaranteeCheckPrincipal', 'guaranteeCheckTotal'];
        $out = [];
        foreach ($fields as $field) {
            $field = trim((string) $field);
            if ($field !== '' && in_array($field, $known, true) && !in_array($field, $out, true)) $out[] = $field;
        }
        return $out;
    }

    /** @return array<int,int> */
    private static function installments(mixed $value): array
    {
        if (is_string($value)) {
            $value = preg_split('/\s*[,،]\s*/u', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        }
        if (!is_array($value)) return [];
        $out = [];
        foreach ($value as $item) {
            $count = (int) $item;
            if ($count > 0 && !in_array($count, $out, true)) $out[] = $count;
        }
        sort($out);
        return $out;
    }

    private static function amount(mixed $primary, mixed $fallback): int
    {
        $value = (int) $primary;
        if ($value <= 0) $value = (int) $fallback;
        return max(0, $value);
    }
}
