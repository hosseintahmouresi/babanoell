<?php
declare(strict_types=1);

use Babanoell\Loans\Domain\InputValidator;

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) require $file;
});

function expect(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function validInput(): array
{
    return [
        'full_name'=>'متقاضی نمونه', 'father_name'=>'پدر نمونه', 'certificate_number'=>'۱۲۳۴۵',
        'certificate_city'=>'تهران', 'occupation'=>'retired', 'national_code'=>'۰۰۱۳۵۴۳۳۱۸',
        'mobile_number'=>'۰۹۱۲۱۲۳۴۵۶۷', 'birth_date'=>'۱۴۰۰/۰۱/۰۱', 'postal_code'=>'۱۲۳۴۵۶۷۸۹۰',
        'residential_address'=>'تهران', 'work_address'=>'تهران', 'requested_amount'=>'۱۰۰۰۰۰۰',
        'installment_count'=>'۶', 'installment_interval'=>'۱', 'first_due_date'=>'۱۴۰۵/۰۷/۰۱',
        'order_items'=>[['name'=>'کالای نمونه','qty'=>'۱','unit_price'=>'۱۰۰۰۰۰۰']],
    ];
}

foreach (['certificate_city'=>'محل صدور شناسنامه الزامی است.', 'occupation'=>'انتخاب شغل الزامی است.'] as $field=>$message) {
    $input = validInput();
    $input[$field] = '';
    $failed = false;
    try { InputValidator::request($input, true); } catch (InvalidArgumentException $error) { $failed = $error->getMessage() === $message; }
    expect($failed, 'Submitted requests must require '.$field);
}

$valid = InputValidator::request(validInput(), true);
expect($valid['certificate_city'] === 'تهران' && $valid['occupation'] === 'retired', 'Valid required reference fields were not preserved');
$withoutManualDue = validInput();
unset($withoutManualDue['first_due_date']);
$derived = InputValidator::request($withoutManualDue, true);
expect($derived['first_due_date'] === null, 'Validator should defer first due calculation to the request service');
echo "Required reference fields tests passed.\n";
