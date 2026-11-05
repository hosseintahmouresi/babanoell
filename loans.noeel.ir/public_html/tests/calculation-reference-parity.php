<?php
declare(strict_types=1);

use Babanoell\Loans\Calculation\CalculatorRegistry;

if (PHP_SAPI !== 'cli') exit(1);

$serviceRoot = dirname(__DIR__);
$pluginRoot = dirname($serviceRoot, 2).'/wordpress/plugins/my-loan-request-plugin';
$pluginHeader = file_get_contents($pluginRoot.'/my-loan-request-plugin.php', false, null, 0, 1024);
if (!is_string($pluginHeader) || preg_match('/^Version:\s*([^\r\n]+)\s*$/m', $pluginHeader, $matches) !== 1) {
    throw new RuntimeException('Could not determine WordPress reference plugin version.');
}
$version = trim($matches[1]);

define('ABSPATH', $pluginRoot.'/');
// This file defines only pure PMT/PV and loan calculation functions.
require $pluginRoot.'/includes/loan-calculations.php';
spl_autoload_register(static function (string $class) use ($serviceRoot): void {
    $prefix = 'Babanoell\\Loans\\';
    if (str_starts_with($class, $prefix)) {
        $file = $serviceRoot.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
        if (is_file($file)) require $file;
    }
});

$cases = json_decode((string) file_get_contents(__DIR__.'/fixtures/golden-calculations.json'), true, 512, JSON_THROW_ON_ERROR);
$market = $cases[0]['settings'];
$leasing = $cases[2]['settings'];
$cases[] = [
    'name'=>'market_missing_optional_settings', 'type'=>'market', 'amount'=>100000000.5, 'installments'=>6, 'interval'=>1,
    'settings'=>['fixed_monthly_rate'=>0, 'prepayment_percent'=>0], 'commission'=>null,
];
$cases[] = [
    'name'=>'leasing_missing_optional_settings', 'type'=>'leasing', 'amount'=>100000000.5, 'installments'=>12, 'interval'=>3,
    'settings'=>['interest_rate'=>0, 'effective_interest_rate'=>0, 'credit_share_percent'=>100], 'commission'=>null,
];
foreach (['market'=>$market, 'leasing'=>$leasing] as $type=>$settings) {
    $cases[] = [
        'name'=>$type.'_numeric_string_settings', 'type'=>$type, 'amount'=>100000000.25, 'installments'=>12, 'interval'=>1,
        'settings'=>array_map(static fn ($value) => is_int($value) || is_float($value) ? ' '.(string) $value.' ' : $value, $settings), 'commission'=>0.0,
    ];
    // The plugin's saved settings use canonical numbers and the historical babanovel key.
    // Loans also supports localized settings and the alias key in existing snapshots.
    $localized = array_replace($settings, ['babanoell_deductions_percent'=>'۱٫۵٪', 'acceptor_deductions_amount'=>'۱۲٬۵۰۰٫۲۵']);
    unset($localized['babanovel_deductions_percent']);
    $cases[] = [
        'name'=>$type.'_historical_snapshot_representation', 'type'=>$type, 'amount'=>100000000.25, 'installments'=>12, 'interval'=>1,
        'settings'=>array_replace($settings, ['babanovel_deductions_percent'=>1.5, 'acceptor_deductions_amount'=>12500.25]),
        'loan_settings'=>$localized, 'commission'=>null,
    ];
    foreach ([0, -1] as $invalid) {
        $cases[] = ['name'=>$type.'_invalid_amount_'.$invalid, 'type'=>$type, 'amount'=>$invalid, 'installments'=>12, 'interval'=>1, 'settings'=>$settings, 'commission'=>null];
        $cases[] = ['name'=>$type.'_invalid_count_'.$invalid, 'type'=>$type, 'amount'=>100000000, 'installments'=>$invalid, 'interval'=>1, 'settings'=>$settings, 'commission'=>null];
        if ($type === 'leasing') {
            $cases[] = ['name'=>$type.'_invalid_interval_'.$invalid, 'type'=>$type, 'amount'=>100000000, 'installments'=>12, 'interval'=>$invalid, 'settings'=>$settings, 'commission'=>null];
        }
    }
}

// Fixed grids keep troublesome rounding cases reproducible across repeated runs.
$amounts = [100000000, 100000000.01, 123456789.49, 250000001.5, 400000000.75];
$commissions = [null, 0.0, 1.75, 100.0];
foreach ($amounts as $index=>$amount) {
    foreach ([1, 6, 12, 18, 36, 600] as $installments) {
        foreach ($commissions as $commission) {
            foreach ([[0,0], [0.000000000001,0.01], [2.5,17.25], [23.0,100], [60,1000]] as [$rate,$prepayment]) {
                $cases[] = [
                    'name'=>"market_{$index}_{$installments}_{$commission}_{$rate}_{$prepayment}", 'type'=>'market',
                    'amount'=>$amount, 'installments'=>$installments, 'interval'=>1, 'commission'=>$commission,
                    'settings'=>array_replace($market, ['fixed_monthly_rate'=>$rate, 'prepayment_percent'=>min($prepayment,100)]),
                ];
            }
            foreach ([1, 2, 3, 6] as $interval) {
                if ($installments % $interval !== 0) continue;
                foreach ([[0,0,100], [0,25,75.5], [23,0,83.25], [23,23,80], [23,25,80], [25,23,99.99], [0.000000000001,0.000000000002,0.5], [1000,999.9,90]] as [$nominal,$effective,$share]) {
                    $cases[] = [
                        'name'=>"leasing_{$index}_{$installments}_{$interval}_{$commission}_{$nominal}_{$effective}_{$share}", 'type'=>'leasing',
                        'amount'=>$amount, 'installments'=>$installments, 'interval'=>$interval, 'commission'=>$commission,
                        'settings'=>array_replace($leasing, ['interest_rate'=>$nominal, 'effective_interest_rate'=>$effective, 'credit_share_percent'=>$share,
                            'other_deductions_amount'=>195000.25, 'acceptor_deductions_amount'=>175000.5, 'additional_deductions_percent'=>0.125]),
                    ];
                }
            }
        }
    }
}

$registry = new CalculatorRegistry();
$failures = 0;
foreach ($cases as $fixture) {
    $type = $fixture['type'];
    $amount = (float) $fixture['amount'];
    $installments = (int) $fixture['installments'];
    $interval = (int) $fixture['interval'];
    $settings = $fixture['settings'];
    $commission = $fixture['commission'] === null ? null : (float) $fixture['commission'];
    $reference = $type === 'market'
        ? calculateMarketLoan($amount, $installments, $settings, $commission)
        : calculateLeasingLoan($amount, $installments, $interval, $settings, $commission);
    $actual = $registry->calculate($type, $amount, $installments, $interval, $fixture['loan_settings'] ?? $settings, $commission);
    if ($reference === $actual) continue;

    $failures++;
    foreach (array_unique([...array_keys($reference), ...array_keys($actual)]) as $key) {
        if (($reference[$key] ?? null) === ($actual[$key] ?? null)) continue;
        fwrite(STDERR, sprintf("%s %s MLR=%s Loans=%s\n", $fixture['name'], $key, var_export($reference[$key] ?? null, true), var_export($actual[$key] ?? null, true)));
    }
    if (array_keys($reference) !== array_keys($actual)) {
        fwrite(STDERR, $fixture['name']." result field names or order differ\n");
    }
}

printf("WordPress MLR %s calculator comparison: %d cases, %d mismatches.\n", $version, count($cases), $failures);
exit($failures === 0 ? 0 : 1);
