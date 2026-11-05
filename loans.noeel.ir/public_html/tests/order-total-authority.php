<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit(1);
require dirname(__DIR__).'/src/Domain/InputValidator.php';

$result = Babanoell\Loans\Domain\InputValidator::cleanOrderItems([
    ['name'=>'کالای نمونه','qty'=>3,'unit_price'=>'100.25','total_price'=>'1.00'],
    ['name'=>'خدمت نمونه','qty'=>2,'unit_price'=>'50.10','total_price'=>'9000'],
    ['name'=>'ردیف بدون قیمت','qty'=>1,'unit_price'=>'0','total_price'=>'800'],
]);
if (count($result['items']) !== 2
    || abs($result['items'][0]['total_price'] - 300.75) > 0.00001
    || abs($result['items'][1]['total_price'] - 100.20) > 0.00001
    || abs($result['total'] - 400.95) > 0.00001) {
    fwrite(STDERR, "Order totals do not match the server calculation.\n");
    exit(1);
}
echo "[PASS] Loan order totals use saved quantities and unit prices.\n";
