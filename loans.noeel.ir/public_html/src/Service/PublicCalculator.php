<?php
declare(strict_types=1);

namespace Babanoell\Loans\Service;

use Babanoell\Loans\Calculation\CalculatorRegistry;
use Babanoell\Loans\Domain\InputValidator;
use Babanoell\Loans\Domain\PlanRules;
use Babanoell\Loans\Domain\PlanSettingsValidator;
use Babanoell\Loans\Repository\PdoLoanRepository;
use InvalidArgumentException;

final class PublicCalculator
{
    private const RESULTS = ['loanAmount', 'numberOfInstallments', 'prepayment', 'installmentAmount', 'totalPayment'];

    public function __construct(private readonly PdoLoanRepository $plans, private readonly CalculatorRegistry $calculators) {}

    public function catalog(int $page): array
    {
        $result = $this->plans->listPlansForContext(max(1, $page), 100, 'calculator');
        $result['items'] = array_map(self::view(...), $result['items']);
        return $result;
    }

    public function quote(array $input): array
    {
        $id = $input['plan_id'] ?? null;
        if (!is_string($id) || preg_match('/^[a-f0-9]{26}$/D', $id) !== 1
            || array_diff(array_keys($input), ['plan_id','amount','installment_count','installment_interval']) !== []) {
            throw new InvalidArgumentException('ورودی محاسبه معتبر نیست.');
        }
        $plan = $this->plans->getPlan($id);
        if ($plan === null || $plan['status'] !== 'active' || !PlanRules::visibleIn($plan, 'calculator')) {
            throw new InvalidArgumentException('طرح در محاسبه‌گر عمومی در دسترس نیست.');
        }
        foreach (['amount','installment_count','installment_interval'] as $field) {
            if (!array_key_exists($field, $input) && $field === 'installment_interval') continue;
            $value = $input[$field] ?? null;
            if ((!is_string($value) && !is_int($value) && !is_float($value)) || strlen((string) $value) > 64) {
                throw new InvalidArgumentException('مبلغ و تعداد اقساط معتبر نیست.');
            }
        }
        $amount = InputValidator::money($input['amount']);
        $count = InputValidator::integer($input['installment_count']);
        $interval = InputValidator::integer($input['installment_interval'] ?? 1);
        if (!is_finite($amount) || $amount <= 0 || $count <= 0 || $interval <= 0) throw new InvalidArgumentException('مبلغ و تعداد اقساط معتبر نیست.');
        (new CalculationService($this->plans, $this->calculators))->validateInput($plan, $amount, $count, $interval);
        $quote = $this->calculators->calculate((string) $plan['type'], $amount, $count, $interval, $plan['settings']);
        if ($quote === []) throw new InvalidArgumentException('محاسبه با این ورودی‌ها ممکن نیست.');
        return ['plan'=>self::view($plan), 'result'=>array_intersect_key($quote, array_flip(self::RESULTS))];
    }

    private static function view(array $plan): array
    {
        $settings = (new PlanSettingsValidator())->normalized($plan['settings']);
        $labels = \Babanoell\Loans\Domain\RequiredDocumentCatalog::all();
        $documents = [];
        foreach (PlanRules::requiredDocuments($plan) as $code) {
            if (is_string($code) && isset($labels[$code])) $documents[$code] = $labels[$code];
        }
        return [
            'id'=>(string) $plan['id'], 'name'=>(string) $plan['name'], 'type'=>(string) $plan['type'],
            'min_amount'=>(int) ($settings['min_amount'] ?? 0), 'max_amount'=>(int) ($settings['max_amount'] ?? 0),
            'installments'=>array_values(array_map('intval', (array) ($settings['active_installments'] ?? []))),
            'min_interval'=>$plan['type'] === 'leasing' ? (int) ($settings['min_interval'] ?? 1) : 1,
            'max_interval'=>$plan['type'] === 'leasing' ? (int) ($settings['max_interval'] ?? 1) : 1,
            'conditions'=>trim(strip_tags((string) ($plan['conditions_text'] ?? ''))),
            'documents'=>array_values($documents),
        ];
    }
}
