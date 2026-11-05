<?php

declare(strict_types=1);

use Babanoell\Finance\App\Config;
use Babanoell\Finance\Http\HttpResponse;
use Babanoell\Finance\Http\HttpTransportInterface;
use Babanoell\Finance\Http\LoansClient;
use Babanoell\Finance\Http\PartnersClient;
use Babanoell\Finance\Platform\PayloadAuth;
use Babanoell\Finance\Repository\PdoFinanceRepository;
use Babanoell\Finance\Service\MerchantCycleException;
use Babanoell\Finance\Service\MerchantScheduleService;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Finance\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) require_once $file;
});

function checkSchedule(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function scheduleRejects(callable $operation, string $reason): void
{
    try { $operation(); }
    catch (Throwable $error) {
        $actual = $error instanceof MerchantCycleException ? $error->publicCode : $error->getMessage();
        checkSchedule(str_contains($actual, $reason), 'Unexpected rejection: '.$actual);
        return;
    }
    throw new RuntimeException('Expected rejection: '.$reason);
}

final class ScheduleFixturePdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace([' FOR UPDATE','NOW(6)'], ['', 'CURRENT_TIMESTAMP'], $query), $options);
    }
}

function openScheduleFixture(string $root): PDO
{
    $dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
    $user = getenv('BABANOELL_TEST_MARIADB_USER');
    $password = getenv('BABANOELL_TEST_MARIADB_PASSWORD');
    $options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
    if ($dsn === false && $user === false && $password === false) {
        return new ScheduleFixturePdo('sqlite::memory:', options: $options);
    }
    $valid = is_string($dsn) && preg_match('/^mysql:host=127\.0\.0\.1;port=([0-9]{1,5});dbname=(babanoell_fixture_[a-zA-Z0-9_]{1,46})(?:;charset=utf8mb4)?$/D', $dsn, $parts)
        && (int) $parts[1] >= 1 && (int) $parts[1] <= 65535 && is_string($user) && $user !== '' && is_string($password);
    checkSchedule($valid, 'MariaDB requires explicit TCP loopback, a dedicated babanoell_fixture_* schema, and test credentials.');
    $db = new PDO('mysql:host=127.0.0.1;port='.(int) $parts[1].';dbname='.$parts[2].';charset=utf8mb4', $user, $password,
        $options + [PDO::ATTR_EMULATE_PREPARES=>false]);
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([hash('sha256', 'merchant-schedule:'.$parts[2])]);
    checkSchedule((int) $lock->fetchColumn() === 1, 'Fixture schema is in use.');
    checkSchedule($db->query('SELECT DATABASE()')->fetchColumn() === $parts[2], 'Unexpected fixture database.');
    foreach (['tables'=>'table_schema','triggers'=>'trigger_schema','events'=>'event_schema','routines'=>'routine_schema'] as $kind=>$column) {
        checkSchedule((int) $db->query('SELECT COUNT(*) FROM information_schema.'.$kind.' WHERE '.$column.'=DATABASE()')->fetchColumn() === 0,
            'Fixture schema must be empty.');
    }
    foreach (['202610010001_create_finance_core.php','202610010002_create_cycles_receipts.php','202610010003_create_reconciliation_audit.php'] as $file) {
        $migration = require $root.'/database/migrations/'.$file;
        $migration->up($db);
    }
    return $db;
}

final class ScheduleTransport implements HttpTransportInterface
{
    public const SECRET = 'synthetic-finance-schedule-signature';
    public array $loans = [];
    public array $denied = [];
    public array $hiddenMerchantNames = [];
    public array $calls = [];
    public string $outcome = 'unavailable';

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        $path = parse_url($url, PHP_URL_PATH);
        if ($method === 'POST') {
            checkSchedule(!isset($headers['Authorization']) && ($headers['X-Noel-Service'] ?? '') === 'finance', 'Projection must use Finance service authorization.');
            $payload = json_decode((string) $body, true, flags: JSON_THROW_ON_ERROR);
            $expected = PayloadAuth::sign('finance', $headers['X-Noel-Timestamp'], $headers['X-Request-Id'], $method, $path, (string) $body, self::SECRET);
            checkSchedule(($headers['X-Noel-Payload-Signature'] ?? '') === $expected, 'Exact body signature must be present.');
            $this->calls[] = [$path,$payload];
            if (str_ends_with($path, '/merchant-reset-sync')) return new HttpResponse(200, ['data'=>['projection'=>['synced'=>true]]]);
            checkSchedule($path === '/api/v1/admin/finance-shadow/merchant-schedule-project', 'Unexpected projection path.');
            if ($this->outcome === 'unavailable') return new HttpResponse(503, null);
            $count = count($payload['items']);
            return new HttpResponse(200, ['data'=>['projection'=>['schedule_id'=>$payload['schedule_id'],
                'projected_count'=>$this->outcome === 'wrong-count' ? $count - 1 : $count]]]);
        }
        checkSchedule(($headers['Authorization'] ?? '') === 'Bearer case-scope', 'Pass the actor bearer on every lookup.');
        if ($path === '/api/v1/requests') {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            checkSchedule(($query['status'] ?? '') === 'granted' && ($query['settlement_queue'] ?? '') === 'schedule'
                 && !isset($query['include_settlement_amounts']), 'Scan only the scheduling queue.');
            $items = array_values(array_filter($this->loans, fn(array $case): bool => ($query['merchant_id'] ?? $case['merchant_id']) === $case['merchant_id']
                && !in_array($case['id'], $this->denied, true)));
            return new HttpResponse(200, ['data'=>['items'=>array_slice($items, ((int) $query['page'] - 1) * (int) $query['per_page'], (int) $query['per_page']), 'total'=>count($items)]]);
        }
        $id = basename($path);
        if (str_contains($path,'/merchants/')) {
            if (in_array($id, $this->hiddenMerchantNames, true)) return new HttpResponse(403, null);
            return new HttpResponse(200, ['data'=>['merchant'=>['id'=>$id,'name'=>'Merchant '.substr($id, 0, 1)]]]);
        }
        if (in_array($id, $this->denied, true)) return new HttpResponse(403, null);
        return isset($this->loans[$id]) ? new HttpResponse(200, ['data'=>['request'=>$this->loans[$id]]]) : new HttpResponse(404, null);
    }
}

$db = openScheduleFixture($root);
$sqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
if ($sqlite) $db->exec(<<<'SQL'
CREATE TABLE merchant_settlements (id TEXT PRIMARY KEY, request_id TEXT UNIQUE, merchant_id TEXT, status TEXT, settlement_date TEXT, cycle_id TEXT, note TEXT, actor_user_id TEXT, source TEXT, row_version INTEGER DEFAULT 1);
CREATE TABLE merchant_settlement_history (id TEXT PRIMARY KEY, request_id TEXT, merchant_id TEXT, status TEXT, settlement_date TEXT, cycle_id TEXT, note TEXT, actor_user_id TEXT, source TEXT);
CREATE TABLE settlement_cycles (id TEXT PRIMARY KEY, cycle_no TEXT UNIQUE, merchant_id TEXT, status TEXT DEFAULT 'open', settlement_date TEXT, total_amount TEXT, leasing_total TEXT, merchant_total TEXT, description TEXT, created_by_user_id TEXT, closed_by_user_id TEXT, closed_at TEXT);
CREATE TABLE settlement_cycle_items (cycle_id TEXT, request_id TEXT UNIQUE, settlement_amount TEXT, leasing_amount TEXT, merchant_amount TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(cycle_id, request_id));
CREATE TABLE finance_idempotency (idempotency_key TEXT, operation TEXT, actor_user_id TEXT, response_json TEXT, expires_at TEXT, PRIMARY KEY(idempotency_key, operation));
CREATE TABLE finance_events (id TEXT PRIMARY KEY, event_type TEXT, aggregate_type TEXT, aggregate_id TEXT, actor_user_id TEXT, result TEXT, request_id TEXT, caller_service TEXT, details_json TEXT, ip_address TEXT, user_agent TEXT);
CREATE TABLE bank_settlements (request_id TEXT);
CREATE TABLE financier_payments (request_id TEXT);
CREATE TABLE financial_receipts (cycle_id TEXT, request_id TEXT, submitted_at TEXT);
SQL);
$repository = new PdoFinanceRepository($db);
$transport = new ScheduleTransport();
$config = new Config('finance','test','localhost',3306,'fake','fake','','utf8mb4','https://identity.test','https://loans.test','https://partners.test','https://documents.test',5,ScheduleTransport::SECRET);
$loans = new LoansClient($config, $transport);
$service = new MerchantScheduleService($repository, $loans, new PartnersClient($config, $transport));
$merchantA = str_repeat('a', 26);
$merchantB = str_repeat('b', 26);
$actor = str_repeat('c', 26);
$other = str_repeat('d', 26);
$first = str_repeat('1', 26);
$second = str_repeat('2', 26);
$third = str_repeat('3', 26);
$fourth = str_repeat('4', 26);
$linked = str_repeat('5', 26);
$cycle = str_repeat('6', 26);
$denied = str_repeat('7', 26);
$bearer = 'case-scope';
$iso = '2026-11-27';
$case = static fn(string $id, string $merchant): array => ['id'=>$id,'merchant_id'=>$merchant,'status'=>'granted','settlement_status'=>'awaiting_date','settlement_date'=>null,
    'settlement_cycle_id'=>null, 'full_name'=>'Synthetic applicant', 'plan_name'=>'Synthetic plan','request_no'=>substr($id,0,1),'facility_amount'=>'21000.25','row_version'=>1];
foreach ([[$first,$merchantA],[$second,$merchantB],[$third,$merchantA],[$fourth,$merchantB],[$linked,$merchantA],[$denied,$merchantB]] as [$id,$merchant]) {
    $transport->loans[$id] = $case($id,$merchant);
}
$transport->loans[$second]['settlement_date'] = '0000-00-00 00:00:00.000000';
$transport->loans[$fourth]['settlement_date'] = '2026-11-28 00:00:00';
$transport->denied = [$denied];
$db->prepare("INSERT INTO merchant_settlements(id,request_id,merchant_id,status,actor_user_id,source,note) VALUES(?,?,?,'not_started',?,'finance','saved note')")
    ->execute([$first,$first,$merchantA,$actor]);
$db->prepare("INSERT INTO settlement_cycles(id,cycle_no,merchant_id,created_by_user_id) VALUES(?,'demo',?,?)")->execute([$cycle,$merchantA,$actor]);
$db->prepare('INSERT INTO settlement_cycle_items(cycle_id,request_id,settlement_amount,leasing_amount,merchant_amount) VALUES(?,?,0,0,0)')->execute([$cycle,$linked]);

$candidates = $service->candidates($bearer, ['page'=>1,'per_page'=>2]);
checkSchedule($candidates['page'] === 1 && $candidates['has_next'] === true && array_column($candidates['items'], 'request_id') === [$first,$second], 'Candidate permissions, numeric date sentinels, and pagination.');
checkSchedule($candidates['items'][1]['merchant_name'] === 'Merchant b', 'Merchant display name came from Partners.');
$transport->hiddenMerchantNames = [$merchantB];
checkSchedule($service->candidates($bearer, ['page'=>1,'per_page'=>2])['items'][1]['merchant_name'] === $merchantB,
    'Merchant lookup failure keeps the Loans case eligible and uses its merchant ID as a display fallback.');
checkSchedule(array_column($service->candidates($bearer, ['merchant_id'=>$merchantA])['items'], 'request_id') === [$first,$third], 'Merchant filter excludes case in a manual cycle.');
$input = ['settlement_date'=>'۱۴۰۵/۰۹/۰۶','request_ids'=>[$second,$first]];
scheduleRejects(fn () => $service->create($actor,$bearer,['settlement_date'=>$iso,'request_ids'=>[$denied]],'demo-denied'), 'merchant_schedule_access_denied');
scheduleRejects(fn () => $service->create($actor,$bearer,['settlement_date'=>$iso,'request_ids'=>[$first,$linked]],'demo-linked'), 'merchant_schedule_ineligible');
scheduleRejects(fn () => $service->create($actor,$bearer,['settlement_date'=>'۱۴۰۵/۰۷/۳۱','request_ids'=>[$first]],'demo-date'), 'تاریخ');
scheduleRejects(fn () => $service->create($actor,$bearer,['settlement_date'=>$iso,'request_ids'=>[$first,$first]],'demo-duplicate'), 'تکراری');
$trigger = $sqlite ? "BEGIN SELECT CASE WHEN NEW.request_id='$second' THEN RAISE(ABORT, 'schedule history unavailable') END; END"
    : "BEGIN IF NEW.request_id='$second' THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='schedule history unavailable'; END IF; END";
$db->exec('CREATE TRIGGER reject_schedule_history BEFORE INSERT ON merchant_settlement_history FOR EACH ROW '.$trigger);
scheduleRejects(fn () => $service->create($actor,$bearer,$input,'demo-schedule'), 'schedule history unavailable');
checkSchedule($repository->snapshot($first)['merchant_settlement']['status'] === 'not_started'
    && $repository->snapshot($second)['merchant_settlement'] === null
    && (int) $db->query('SELECT COUNT(*) FROM finance_idempotency')->fetchColumn() === 0
    && (int) $db->query('SELECT COUNT(*) FROM finance_events')->fetchColumn() === 0, 'Failed batch rolls back every row and receipt.');
$db->exec('DROP TRIGGER reject_schedule_history');
$create = $service->create($actor,$bearer,$input,'demo-schedule');
$id = $create['schedule']['id'];
checkSchedule(!$create['replayed'] && $create['schedule'] === ['id'=>$id,'settlement_date'=>$iso,'item_count'=>2,'projection_status'=>'pending'], 'Finance commits before a failing projection.');
checkSchedule(array_column($transport->calls[0][1]['items'],'merchant_id') === [$merchantA,$merchantB], 'Project cases across merchants sorted by request ID.');
checkSchedule($repository->snapshot($first)['merchant_settlement']['note'] === 'saved note' && $repository->snapshot($second)['merchant_settlement']['settlement_date'] === $iso, 'Existing notes survive and newly created settlements store an ISO date.');
$lockedReplay = $repository->createMerchantSchedule($transport->calls[0][1]['items'], $iso, $actor, 'demo-schedule',
    hash('sha256', \Babanoell\Finance\Support\Json::encode([$iso, [$first,$second]])));
checkSchedule($lockedReplay === ['schedule_id'=>$id,'replayed'=>true], 'Unique-key reservation returns the already committed schedule.');
checkSchedule($repository->bulkReadyMerchantStates([$first,$second]) === [], 'Pending projection excludes both rows from step two.');
scheduleRejects(fn () => $repository->createBulkMerchantCycle(['merchant_id'=>$merchantA,'settlement_date'=>$iso,'items'=>[['request_id'=>$first]]],
    [$first=>2], '', $actor, 'stale-bulk-preview', str_repeat('a',64)), 'merchant_schedule_projection_pending');
scheduleRejects(fn () => $repository->recordMerchantSettlement($first,$merchantA,'pending','2026-12-01',null,'',$actor), 'merchant_schedule_projection_pending');
scheduleRejects(fn () => $repository->resetMerchantSettlement($first,$merchantA,$actor,'Synthetic reset reason',2,true), 'merchant_schedule_projection_pending');
scheduleRejects(fn () => $repository->addCycleItem($cycle,$first,100,0,100,$actor,$merchantA,'demo-manual-item'), 'merchant_schedule_projection_pending');
scheduleRejects(fn () => $repository->withMerchantResetProjection($first,2,static fn () => throw new RuntimeException('reset should never dispatch')), 'merchant_reset_projection_conflict');
scheduleRejects(fn () => $service->create($other,$bearer,$input,'demo-schedule'), 'idempotency_conflict');
scheduleRejects(fn () => $service->create($actor,$bearer,['settlement_date'=>'2026-12-01','request_ids'=>[$first,$second]],'demo-schedule'), 'idempotency_conflict');
$transport->denied[] = $second;
scheduleRejects(fn () => $service->get($id,$bearer), 'merchant_schedule_access_denied');
scheduleRejects(fn () => $service->retry($id,$other,$bearer), 'merchant_schedule_access_denied');
$transport->denied = [$denied];
$transport->outcome = 'wrong-count';
checkSchedule($service->retry($id,$other,$bearer)['projection_status'] === 'pending', 'Incomplete upstream acknowledgement leaves the schedule recoverable.');
$transport->outcome = 'synced';
$repeat = $service->create($actor,$bearer,['settlement_date'=>$iso,'request_ids'=>[$first,$second]],'demo-schedule');
checkSchedule($repeat['replayed'] && $repeat['schedule']['id'] === $id && $repeat['schedule']['projection_status'] === 'synced', 'ISO replay recognizes the original Jalali date and does not reschedule.');
checkSchedule($service->get($id,$bearer)['projection_status'] === 'synced' && count($repository->bulkReadyMerchantStates([$first,$second])) === 2, 'Synced dates unlock the cycle flow.');
checkSchedule(count($transport->calls) === 3 && $transport->calls[1][1] === $transport->calls[0][1] && $transport->calls[2][1] === $transport->calls[0][1], 'Retries sign the same original actor, IDs and date.');
checkSchedule((int) $db->query('SELECT COUNT(*) FROM merchant_settlement_history')->fetchColumn() === 2, 'One history record per affected case.');
checkSchedule((int) $db->query("SELECT COUNT(*) FROM finance_events WHERE event_type='merchant_schedule.projected'")->fetchColumn() === 1, 'Projection completion is durable and unique.');
$repository->resetMerchantSettlement($first,$merchantA,$actor,'Synthetic reset reason',2,true);
$resetReply = $repository->withMerchantResetProjection($first,3,fn () => $loans->syncMerchantSettlementResetShadow($first,$actor,'Synthetic reset reason',54));
checkSchedule($resetReply->ok() && $transport->calls[3][1]['expected_row_version'] === 54, 'Reset dispatch includes the Loans version.');
checkSchedule($service->retry($id,$other,$bearer)['projection_status'] === 'synced' && count($transport->calls) === 4, 'Retrying an old schedule after reset does not resend it.');

echo '[PASS] Finance merchant schedule candidates, atomic writes, permissions, retries and reset barriers on '.($sqlite ? 'SQLite' : 'MariaDB').".\n";
