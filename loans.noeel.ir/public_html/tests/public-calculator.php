<?php
declare(strict_types=1);

use Babanoell\Loans\Calculation\CalculatorRegistry;
use Babanoell\Loans\Database\MigrationRunner;
use Babanoell\Loans\Repository\PdoLoanRepository;
use Babanoell\Loans\Service\PublicCalculator;

$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (str_starts_with($class, $prefix)) require $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
});
$dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
if (!is_string($dsn) || !preg_match('/^mysql:host=127\.0\.0\.1;port=\d{4,5};dbname=babanoell_fixture_bulk_[a-f0-9]{12};charset=utf8mb4$/D', $dsn)) {
    throw new RuntimeException('A disposable loopback MariaDB instance is required.');
}
$pdo = new PDO($dsn, (string) getenv('BABANOELL_TEST_MARIADB_USER'), (string) getenv('BABANOELL_TEST_MARIADB_PASSWORD'), [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
if ((int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE()')->fetchColumn() !== 0) {
    throw new RuntimeException('Use an empty fixture database.');
}
(new MigrationRunner($pdo, $root.'/database/migrations'))->up();
$repository = new PdoLoanRepository($pdo);
$calculator = new CalculatorRegistry();
$public = new PublicCalculator($repository, $calculator);
$actor = str_repeat('a', 26);
$settings = ['min_amount'=>10000000,'max_amount'=>200000000,'active_installments'=>[6,12],'fixed_monthly_rate'=>2,'prepayment_percent'=>10];
$visible = $repository->createPlan($actor, 'FIXTURE-PUBLIC', 'طرح عمومی آزمایشی', 'market', $settings, [], ['national_card'], '', ['visibility_contexts'=>['calculator']]);
$hidden = $repository->createPlan($actor, 'FIXTURE-HIDDEN', 'طرح آزمایشی پذیرنده', 'market', $settings, [], [], '', ['visibility_contexts'=>['merchant_request']]);
$inactive = $repository->createPlan($actor, 'FIXTURE-INACTIVE', 'طرح غیرفعال آزمایشی', 'market', $settings, [], [], '', ['visibility_contexts'=>['calculator']]);
$repository->setPlanStatus($visible['id'], 'active');
$repository->setPlanStatus($hidden['id'], 'active');
$repository->setPlanStatus($inactive['id'], 'inactive');
$available = array_column($public->catalog(1)['items'], 'id');
if (!in_array($visible['id'], $available, true) || in_array($hidden['id'], $available, true) || in_array($inactive['id'], $available, true)) throw new RuntimeException('Public plan visibility mismatch.');
$input = ['plan_id'=>$visible['id'], 'amount'=>'۱۰۰٬۰۰۰٬۰۰۰', 'installment_count'=>'۶', 'installment_interval'=>'۱'];
$quote = $public->quote($input);
if ($quote['plan']['documents'] !== ['کارت ملی']) throw new RuntimeException('The public calculator must show the required document label.');
$expected = $calculator->calculate('market', 100000000, 6, 1, $settings);
if ($quote['result']['installmentAmount'] !== $expected['installmentAmount'] || isset($quote['result']['acceptorPayment'], $quote['plan']['settings'])) {
    throw new RuntimeException('Guest quote must match the calculation engine and only expose published fields.');
}
foreach ([['plan_id'=>$hidden['id']], ['plan_id'=>$inactive['id']], ['amount'=>1], ['amount'=>[]], ['installment_count'=>7], ['commission_override'=>1]] as $invalid) {
    try { $public->quote(array_replace($input, $invalid)); }
    catch (InvalidArgumentException) { continue; }
    throw new RuntimeException('An invalid public quote was accepted.');
}
if ((int) $pdo->query('SELECT COUNT(*) FROM calculation_runs')->fetchColumn() !== 0) throw new RuntimeException('Guest estimates must not persist.');
echo "PASS: MariaDB public calculator visibility, localized input, actual result and absence of stored guest estimates.\n";
