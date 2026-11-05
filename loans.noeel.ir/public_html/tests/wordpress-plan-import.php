<?php
declare(strict_types=1);

use Babanoell\Loans\Domain\PlanRules;
use Babanoell\Loans\Domain\PlanSettingsValidator;
use Babanoell\Loans\Domain\RequiredDocumentCatalog;
use Babanoell\Loans\Domain\WordpressPlanMapper;

if (PHP_SAPI !== 'cli') exit(1);

$serviceRoot = dirname(__DIR__);
$reference = dirname($serviceRoot, 2).'/docs/data/wordpress-reference/plans.json';
if (!is_file($reference)) {
    fwrite(STDERR, "Reference file missing: {$reference}\n");
    exit(1);
}

spl_autoload_register(static function (string $class) use ($serviceRoot): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $serviceRoot.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) require $file;
});

$payload = json_decode((string) file_get_contents($reference), true, 512, JSON_THROW_ON_ERROR);
$allowed = array_map('intval', $payload['allowed_plan_ids'] ?? []);
$validator = new PlanSettingsValidator();
$knownDocuments = RequiredDocumentCatalog::all();
$failures = [];
$checked = 0;

foreach ($payload['plans'] as $plan) {
    $wordpressId = (int) $plan['wp_id'];
    if (!in_array($wordpressId, $allowed, true)) continue;
    $checked++;
    $input = WordpressPlanMapper::toPlanInput($plan);
    $label = $input['code'].' '.$input['name'];

    $errors = $validator->validate($input['type'], $input['settings']);
    $rules = PlanRules::normalize($input, $input['settings']);
    $errors = array_merge($errors, PlanRules::validate($rules));

    foreach ($input['required_documents'] as $document) {
        if (!isset($knownDocuments[$document])) $errors[] = 'نوع مدرک ناشناخته: '.$document;
    }
    if (($input['settings']['active_installments'] ?? []) === []) $errors[] = 'تعداد اقساط فعال خالی است.';
    if ($input['settings']['max_amount'] <= 0) $errors[] = 'حداکثر مبلغ تعیین نشده است.';
    if (trim($input['name']) === '') $errors[] = 'نام طرح خالی است.';
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,79}$/', $input['code'])) $errors[] = 'کد طرح نامعتبر است.';

    if ($errors !== []) $failures[$label] = array_values(array_unique($errors));
    else echo "ok   {$label} | ".count($input['required_documents'])." مدرک | ".implode(',', $input['settings']['active_installments'])." قسط\n";
}

if ($checked === 0) $failures['reference'] = ['هیچ طرح مجازی در فایل مرجع پیدا نشد.'];
if ($failures !== []) {
    foreach ($failures as $label => $errors) {
        fwrite(STDERR, "FAIL {$label}\n  - ".implode("\n  - ", $errors)."\n");
    }
    fwrite(STDERR, sprintf("\n%d/%d plans failed validation.\n", count($failures), $checked));
    exit(1);
}

echo "\nall {$checked} allowed WordPress plans map to a valid platform payload.\n";
