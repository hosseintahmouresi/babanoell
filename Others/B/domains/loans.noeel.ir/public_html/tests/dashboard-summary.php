<?php
declare(strict_types=1);

spl_autoload_register(static function (string $class): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = dirname(__DIR__) . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
    if (is_file($file)) require $file;
});

use Babanoell\Loans\Domain\DashboardPeriod;
use Babanoell\Loans\Repository\PdoLoanRepository;
use Babanoell\Loans\Security\AccessDeniedException;
use Babanoell\Loans\Security\Principal;
use Babanoell\Loans\Service\DashboardService;

$failures = 0;
$checks = 0;
function dashboardCheck(bool $condition, string $message = 'Unexpected result'): void
{
    if (!$condition) throw new RuntimeException($message);
}
function dashboardCase(string $name, callable $test): void
{
    global $checks, $failures;
    $checks++;
    try { $test(); echo "[PASS] $name\n"; }
    catch (Throwable $error) { $failures++; echo "[FAIL] $name: {$error->getMessage()}\n"; }
}

dashboardCase('Loans provides dashboard aggregation and Jalali period contracts', static function (): void {
    dashboardCheck(class_exists(DashboardService::class), 'DashboardService is not implemented');
    dashboardCheck(class_exists(DashboardPeriod::class), 'DashboardPeriod is not implemented');
});
if (!class_exists(DashboardService::class) || !class_exists(DashboardPeriod::class)) exit(1);

dashboardCase('Jalali month uses half-open UTC boundaries in Tehran', static function (): void {
    $period = DashboardPeriod::current(new DateTimeImmutable('2026-10-29T12:00:00Z'));
    dashboardCheck($period === ['calendar'=>'jalali', 'timezone'=>'Asia/Tehran', 'label'=>'1405/08',
        'from_utc'=>'2026-10-22 20:30:00', 'to_utc'=>'2026-11-21 20:30:00']);
    dashboardCheck(DashboardPeriod::current(new DateTimeImmutable('2026-10-22T20:29:59Z'))['label'] === '1405/07');
    dashboardCheck(DashboardPeriod::current(new DateTimeImmutable('2026-10-22T20:30:00Z'))['label'] === '1405/08');
});
dashboardCase('Esfand and Nowruz roll the Jalali year without depending on server timezone', static function (): void {
    $old = date_default_timezone_get();
    date_default_timezone_set('Pacific/Honolulu');
    try {
        $period = DashboardPeriod::current(new DateTimeImmutable('2026-03-20T20:29:59Z'));
        dashboardCheck($period['label'] === '1404/12');
        dashboardCheck($period['from_utc'] === '2026-02-19 20:30:00');
        dashboardCheck($period['to_utc'] === '2026-03-20 20:30:00');
        $next = DashboardPeriod::current(new DateTimeImmutable('2026-03-20T20:30:00Z'));
        dashboardCheck($next['label'] === '1405/01');
        dashboardCheck($next['to_utc'] === '2026-04-20 20:30:00');
    } finally { date_default_timezone_set($old); }
});

if (!extension_loaded('pdo_sqlite')) { fwrite(STDERR, "PDO SQLite is required; run tools/test.php\n"); exit(1); }
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec('CREATE TABLE loan_requests (id TEXT PRIMARY KEY, request_no TEXT, status TEXT, order_total DECIMAL(18,2),
    requested_amount DECIMAL(18,2), created_at TEXT, updated_at TEXT, created_by_user_id TEXT,
    applicant_user_id TEXT, acceptor_user_id TEXT, assigned_bank_user_id TEXT, assigned_operations_user_id TEXT,
    organization_ref TEXT, bank_organization_ref TEXT, branch_ref TEXT, merchant_id TEXT)');
$owner = str_repeat('a', 26);
$other = str_repeat('b', 26);
$merchant = str_repeat('c', 26);
$insert = $pdo->prepare('INSERT INTO loan_requests (id,request_no,status,order_total,requested_amount,created_at,updated_at,
    created_by_user_id,merchant_id,organization_ref,branch_ref,bank_organization_ref) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)');
$add = static function (int $id, string $status, string $order, string $amount, string $at, string $actor,
    ?string $merchantId = null, ?string $organization = null, ?string $branch = null, ?string $bank = null) use ($insert): void {
    $insert->execute([str_pad(dechex($id),26,'0',STR_PAD_LEFT),'LN-'.$id,$status,$order,$amount,$at,$at,$actor,
        $merchantId,$organization,$branch,$bank]);
};
$pdo->beginTransaction();
for ($i = 1; $i <= 1205; $i++) $add($i,'under_review','100.25','200.50','2026-10-29 10:00:00',$owner);
$add(1206,'granted','1000.50','1000.50','2026-10-22 20:29:59.999999',$owner);
$add(1207,'rejected','500.25','500.25','2026-06-01 00:00:00',$owner);
$add(1208,'need_correction','50.75','50.75','2026-10-22 20:30:00.000000',$owner);
$add(1209,'draft','25.00','25.00','2026-11-21 20:30:00.000000',$owner);
$add(1210,'under_review','999999.00','999999.00','2026-10-29 10:00:00',$other);
$add(1211,'under_review','40.00','80.00','2026-10-29 10:00:00',$other,$merchant);
$add(1212,'under_review','60.00','90.00','2026-10-29 10:00:00',$other,null,'org-a');
$add(1213,'under_review','70.00','100.00','2026-10-29 10:00:00',$other,null,null,'branch-a');
$add(1214,'under_review','80.00','110.00','2026-10-29 10:00:00',$other,null,null,null,'org-a');
$pdo->commit();
$service = new DashboardService(new PdoLoanRepository($pdo));
$now = new DateTimeImmutable('2026-10-29T12:00:00Z');
$principal = static fn (string $id, array $grants = [], array $permissions = ['loans.requests.read']): Principal =>
    new Principal($id,'Synthetic user',['applicant'],$permissions,['grants'=>$grants]);
$grant = static fn (string $type, string $id, string $effect = 'allow'): array =>
    ['scope_type'=>$type,'scope_id'=>$id,'effect'=>$effect];

dashboardCase('aggregation counts more than 1000 visible cases without another user leaking', static function () use ($service,$principal,$owner,$now): void {
    $result = $service->summary($principal($owner), [], $now);
    dashboardCheck($result['summary'] === ['total_cases'=>1209,'in_progress'=>1206,'need_correction'=>1,'granted'=>1,
        'total_order_amount'=>'122377.75','month_order_amount'=>'120852.00','open_requested_amount'=>'241653.25'], json_encode($result['summary']));
    dashboardCheck(count($result['follow_up']) === 5, 'follow-up limit changed aggregate counts');
    foreach ($result['follow_up'] as $item) {
        dashboardCheck(array_keys($item) === ['id','request_no','status'], 'dashboard exposed unnecessary case fields');
    }
});
dashboardCase('partner membership, organization, bank organization and branch scopes are included', static function () use ($service,$principal,$grant,$merchant,$now): void {
    $result = $service->summary($principal(str_repeat('d',26),[$grant('organization','org-a'),$grant('branch','branch-a')]),[$merchant],$now);
    dashboardCheck($result['summary']['total_cases'] === 4);
    dashboardCheck($result['summary']['total_order_amount'] === '250.00');
    dashboardCheck($result['summary']['open_requested_amount'] === '380.00');
});
dashboardCase('explicit deny scopes override global permission and own-record access', static function () use ($service,$principal,$grant,$owner,$merchant,$now): void {
    $grants = [$grant('organization','org-a','deny'),$grant('branch','branch-a','deny'),
        $grant('merchant',$merchant,'deny'),$grant('loan_request',str_pad('1',26,'0',STR_PAD_LEFT),'deny')];
    $result = $service->summary($principal($owner,$grants,['loans.requests.read','loans.requests.global']),[],$now);
    dashboardCheck($result['summary']['total_cases'] === 1209);
    $denied = $service->summary($principal($owner,[$grant('global','all','deny')],['loans.requests.read','loans.requests.global']),[],$now);
    dashboardCheck($denied['summary']['total_cases'] === 0);
});
dashboardCase('empty scopes produce real zeroes and no follow-up records', static function () use ($service,$principal,$now): void {
    $result = $service->summary($principal(str_repeat('e',26)),[],$now);
    dashboardCheck($result['summary'] === ['total_cases'=>0,'in_progress'=>0,'need_correction'=>0,'granted'=>0,
        'total_order_amount'=>'0.00','month_order_amount'=>'0.00','open_requested_amount'=>'0.00']);
    dashboardCheck($result['follow_up'] === []);
});
dashboardCase('dashboard service rejects a user without request-read permission', static function () use ($service,$principal,$owner,$now): void {
    $denied = false;
    try { $service->summary($principal($owner,[],[]),[],$now); } catch (AccessDeniedException) { $denied = true; }
    dashboardCheck($denied, 'missing permission was accepted');
});
dashboardCase('super admin retains complete visibility', static function () use ($service,$now): void {
    $result = $service->summary(new Principal('root','Admin',['super_admin'],[]),[],$now);
    dashboardCheck($result['summary']['total_cases'] === 1214);
});
echo "Dashboard Loans: $checks checks, $failures failed\n";
exit($failures === 0 ? 0 : 1);
