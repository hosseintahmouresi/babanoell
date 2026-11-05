<?php

declare(strict_types=1);

use Babanoell\Finance\App\Config;
use Babanoell\Finance\Database\Migration;
use Babanoell\Finance\Http\HttpResponse;
use Babanoell\Finance\Http\HttpTransportInterface;
use Babanoell\Finance\Http\LoansClient;
use Babanoell\Finance\Http\PartnersClient;
use Babanoell\Finance\Platform\PayloadAuth;
use Babanoell\Finance\Repository\PdoFinanceRepository;
use Babanoell\Finance\Service\MerchantCycleException;
use Babanoell\Finance\Service\MerchantCycleService;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Finance\\';
    if (!str_starts_with($class, $prefix)) return;
    $path = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require $path;
});

function check(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function expectError(callable $run, string $message): void
{
    try { $run(); }
    catch (Throwable $error) {
        $actual = $error instanceof MerchantCycleException ? $error->publicCode : $error->getMessage();
        check(str_contains($actual, $message), 'Unexpected error: '.$actual);
        return;
    }
    throw new RuntimeException('Expected error: '.$message);
}

// Exercise the transaction and unique keys using in-memory SQL. SQLite serializes
// writes; the production SELECT FOR UPDATE modifiers are MySQL-specific.
final class BulkCycleTestPdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace([' FOR UPDATE', 'NOW(6)'], ['', 'CURRENT_TIMESTAMP'], $query), $options);
    }
}

final class SettlementTestTransport implements HttpTransportInterface
{
    public array $loans = [];
    public array $denied = [];
    public bool $projectionAvailable = false;
    public int $projectionCalls = 0;
    public ?array $lastListQuery = null;
    public const SECRET = 'local-fixture-shared-signing-key';

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        $path = parse_url($url, PHP_URL_PATH);
        if ($method === 'POST') {
            check($path === '/api/v1/admin/finance-shadow/merchant-cycle-project', 'Wrong projection path');
            check(!isset($headers['Authorization']) && $headers['X-Noel-Service'] === 'finance', 'Projection trust context');
            $expected = PayloadAuth::sign('finance', $headers['X-Noel-Timestamp'], $headers['X-Request-Id'], $method, $path, (string) $body, self::SECRET);
            check(($headers['X-Noel-Payload-Signature'] ?? '') === $expected, 'Projection body signature');
            $this->projectionCalls++;
            $payload = json_decode((string) $body, true, flags: JSON_THROW_ON_ERROR);
            return $this->projectionAvailable
                ? new HttpResponse(200, ['data'=>['projection'=>['cycle_id'=>$payload['cycle_id'],'projected_count'=>count($payload['request_ids'])]]])
                : new HttpResponse(503, null);
        }
        check(($headers['Authorization'] ?? '') === 'Bearer fixture-user', 'Borrower visibility requires the user bearer');
        if ($path === '/api/v1/requests') {
            parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
            $this->lastListQuery = $query;
            return new HttpResponse(200, ['data'=>['items'=>array_values($this->loans),'total'=>count($this->loans)]]);
        }
        if (str_starts_with($path, '/api/v1/requests/')) {
            $id = basename($path);
            if (isset($this->denied[$id])) return new HttpResponse(403, null);
            return isset($this->loans[$id]) ? new HttpResponse(200, ['data'=>['request'=>$this->loans[$id]]]) : new HttpResponse(404, null);
        }
        if (str_starts_with($path, '/api/v1/merchants/')) {
            return new HttpResponse(200, ['data'=>['merchant'=>['id'=>basename($path),'name'=>'Fixture Merchant']]]);
        }
        throw new RuntimeException('Unexpected HTTP path');
    }
}

function openBulkCycleFixture(string $root): PDO
{
    $options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
    $dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
    $user = getenv('BABANOELL_TEST_MARIADB_USER');
    $password = getenv('BABANOELL_TEST_MARIADB_PASSWORD');
    if ($dsn === false && $user === false && $password === false) {
        return new BulkCycleTestPdo('sqlite::memory:', options: $options);
    }
    check($dsn !== false && $user !== false && trim($user) !== '' && $password !== false,
        'Set all three BABANOELL_TEST_MARIADB_* variables with a non-empty user to enable MariaDB.');

    // Rebuild the DSN from an allowlist so socket and duplicate-key options cannot override the target.
    $invalidDsn = 'MariaDB fixture requires host=127.0.0.1, an explicit TCP port, and a babanoell_fixture_* database.';
    check(str_starts_with($dsn, 'mysql:'), $invalidDsn);
    $settings = [];
    foreach (explode(';', rtrim(substr($dsn, strlen('mysql:')), ';')) as $part) {
        [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
        check(in_array($key, ['host', 'port', 'dbname', 'charset'], true) && !isset($settings[$key]), $invalidDsn);
        $settings[$key] = $value;
    }
    $port = $settings['port'] ?? '';
    $schema = $settings['dbname'] ?? '';
    check(($settings['host'] ?? '') === '127.0.0.1' && preg_match('/^[0-9]{1,5}$/D', $port) === 1
        && (int) $port > 0 && (int) $port <= 65535 && preg_match('/^babanoell_fixture_[a-zA-Z0-9_]{1,46}$/D', $schema) === 1
        && ($settings['charset'] ?? 'utf8mb4') === 'utf8mb4', $invalidDsn);
    $db = new PDO(sprintf('mysql:host=127.0.0.1;port=%d;dbname=%s;charset=utf8mb4', (int) $port, $schema),
        $user, $password, $options + [PDO::ATTR_EMULATE_PREPARES=>false]);
    check($db->query('SELECT DATABASE()')->fetchColumn() === $schema, 'MariaDB selected a different database.');

    // The connection holds this lock until exit to serialize fixture setup on the same schema.
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([hash('sha256', 'merchant-bulk-cycle:'.$schema)]);
    check((int) $lock->fetchColumn() === 1, 'MariaDB fixture schema is already in use.');
    $empty = $db->query(<<<'SQL'
        SELECT NOT (
            EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.triggers WHERE trigger_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.events WHERE event_schema = DATABASE())
        )
        SQL);
    check((int) $empty->fetchColumn() === 1, 'Use a dedicated empty MariaDB fixture schema.');

    foreach (['202610010001_create_finance_core.php', '202610010002_create_cycles_receipts.php',
        '202610010003_create_reconciliation_audit.php'] as $file) {
        $migration = require $root.'/database/migrations/'.$file;
        check($migration instanceof Migration, 'Invalid Finance fixture migration: '.$file);
        $migration->up($db);
    }
    return $db;
}

$db = openBulkCycleFixture($root);
$isSqlite = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
if ($isSqlite) $db->exec(<<<'SQL'
CREATE TABLE merchant_settlements (id TEXT PRIMARY KEY, request_id TEXT UNIQUE, merchant_id TEXT, status TEXT, settlement_date TEXT, cycle_id TEXT, actor_user_id TEXT, source TEXT, row_version INTEGER DEFAULT 1);
CREATE TABLE merchant_settlement_history (id TEXT PRIMARY KEY, request_id TEXT, merchant_id TEXT, status TEXT, settlement_date TEXT, cycle_id TEXT, actor_user_id TEXT, source TEXT);
CREATE TABLE settlement_cycles (id TEXT PRIMARY KEY, cycle_no TEXT UNIQUE, merchant_id TEXT, status TEXT, settlement_date TEXT, total_amount TEXT, leasing_total TEXT, merchant_total TEXT, description TEXT, created_by_user_id TEXT, closed_by_user_id TEXT, closed_at TEXT);
CREATE TABLE settlement_cycle_items (cycle_id TEXT, request_id TEXT UNIQUE, settlement_amount TEXT, leasing_amount TEXT, merchant_amount TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY(cycle_id, request_id));
CREATE TABLE finance_idempotency (idempotency_key TEXT, operation TEXT, actor_user_id TEXT, response_json TEXT, expires_at TEXT, PRIMARY KEY(idempotency_key, operation));
CREATE TABLE finance_events (id TEXT PRIMARY KEY, event_type TEXT, aggregate_type TEXT, aggregate_id TEXT, actor_user_id TEXT, result TEXT, request_id TEXT, caller_service TEXT, details_json TEXT, ip_address TEXT, user_agent TEXT);
CREATE TABLE financial_receipts (cycle_id TEXT, submitted_at TEXT);
SQL);
$repo = new PdoFinanceRepository($db);
$http = new SettlementTestTransport();
$config = new Config('finance', 'test', 'localhost', 3306, 'unused', 'unused', '', 'utf8mb4', 'https://identity.test', 'https://loans.test', 'https://partners.test', 'https://documents.test', 5, SettlementTestTransport::SECRET);
$service = new MerchantCycleService($repo, new LoansClient($config, $http), new PartnersClient($config, $http));
$merchant = str_repeat('a', 26);
$actor = str_repeat('b', 26);
$caseOne = str_repeat('c', 26);
$caseTwo = str_repeat('d', 26);
$caseThree = str_repeat('e', 26);
$date = '2026-11-27';
$ready = ['status'=>'granted', 'merchant_id'=>$merchant, 'settlement_status'=>'pending', 'settlement_date'=>$date.' 12:00:00.000000', 'settlement_cycle_id'=>null,
    'facility_amount'=>'250000.00','requested_amount'=>'260000.00','acceptor_payment_amount'=>'200000.00','final_settlement_amount'=>'0.00','plan_type'=>'market'];
$http->loans[$caseOne] = ['id'=>$caseOne,'request_no'=>'first'] + $ready;
$http->loans[$caseTwo] = ['id'=>$caseTwo,'request_no'=>'second','plan_type'=>'leasing','final_settlement_amount'=>'150000.50', 'calculation_result'=>['netLeasingPayment'=>'55000.25']] + $ready;
$http->loans[$caseThree] = ['id'=>$caseThree,'request_no'=>'third','settlement_status'=>'awaiting_date'] + $ready;
$insert = $db->prepare('INSERT INTO merchant_settlements(id,request_id,merchant_id,status,settlement_date,actor_user_id) VALUES(?,?,?,?,?,?)');
foreach ([$caseOne, $caseTwo, $caseThree] as $case) $insert->execute([$case, $case, $merchant, 'pending', $date, $actor]);
$bearer = 'fixture-user';
$body = ['merchant_id'=>$merchant, 'settlement_date'=>$date, 'request_ids'=>[$caseTwo, $caseOne]];

$list = $service->candidates($bearer, ['merchant_id'=>$merchant,'settlement_date'=>$date]);
check(count($list['items']) === 2 && count($list['groups']) === 1, 'Only compatible cases appear in the merchant/date group');
check($http->lastListQuery['merchant_id'] === $merchant && $http->lastListQuery['status'] === 'granted'
    && $http->lastListQuery['settlement_queue'] === 'ready', 'Discovery set on the Loans owner API');
$preview = $service->preview($bearer, $body);
check(array_column($preview['items'], 'request_id') === [$caseOne, $caseTwo], 'Stable sorted preview');
check($preview['totals'] === ['facility_amount'=>'500000.00','settlement_amount'=>'405000.75','leasing_amount'=>'55000.25','merchant_amount'=>'350000.50'], 'Canonical integer minor-unit totals');
check($preview['preview_hash'] === $service->preview($bearer, array_replace($body, ['request_ids'=>[$caseOne,$caseTwo]]))['preview_hash'], 'Request order does not change preview hash');
expectError(fn()=>$service->preview($bearer, array_replace($body, ['request_ids'=>[$caseThree]])), 'merchant_cycle_ineligible');
$http->denied[$caseOne] = true;
expectError(fn()=>$service->preview($bearer, $body), 'merchant_cycle_access_denied');
$http->denied = [];
$create = $body + ['description'=>'Fixture cycle', 'preview_hash'=>$preview['preview_hash']];
$db->exec('UPDATE merchant_settlements SET row_version=row_version+1');
expectError(fn()=>$service->create($actor, $bearer, $create, 'merchant-fixture-key'), 'merchant_cycle_preview_changed');
$create['preview_hash'] = $service->preview($bearer, $body)['preview_hash'];
if ($isSqlite) {
    $db->exec("CREATE TRIGGER fail_second_history BEFORE INSERT ON merchant_settlement_history WHEN NEW.request_id = '$caseTwo' BEGIN SELECT RAISE(ABORT, 'Fixture history failure'); END");
} else {
    $db->exec(<<<SQL
        CREATE TRIGGER fail_second_history BEFORE INSERT ON merchant_settlement_history FOR EACH ROW
        BEGIN
            IF NEW.request_id = '$caseTwo' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fixture history failure';
            END IF;
        END
        SQL);
}
try {
    $service->create($actor, $bearer, $create, 'merchant-fixture-key');
    throw new RuntimeException('Expected transaction failure');
} catch (PDOException $error) {
    check(str_contains($error->getMessage(), 'Fixture history failure'), 'Unexpected database failure');
}
check((int) $db->query('SELECT COUNT(*) FROM settlement_cycles')->fetchColumn() === 0, 'No cycle after transaction rollback');
check((int) $db->query('SELECT COUNT(*) FROM settlement_cycle_items')->fetchColumn() === 0, 'Cycle membership writes rolled back');
check((int) $db->query('SELECT COUNT(*) FROM merchant_settlement_history')->fetchColumn() === 0, 'Merchant settlement history rolled back');
check((int) $db->query("SELECT COUNT(*) FROM merchant_settlements WHERE status='settled'")->fetchColumn() === 0, 'Merchant status writes rolled back');
check((int) $db->query('SELECT COUNT(*) FROM finance_idempotency')->fetchColumn() === 0, 'The idempotency reservation rolled back');
$db->exec('DROP TRIGGER fail_second_history');
$result = $service->create($actor, $bearer, $create, 'merchant-fixture-key');
$cycleId = $result['cycle']['id'];
check(!$result['replayed'] && $result['cycle']['status'] === 'closed' && $result['cycle']['projection_status'] === 'pending', 'Finance commits before a failing projection');
check($result['cycle']['merchant_total'] === '350000.50' && $result['cycle']['total_amount'] === '405000.75', 'Merchant and combined totals persisted canonically');
check($repo->bulkMerchantCycle($cycleId)['projection_status'] === 'pending', 'Projection status is reconstructed from durable data');
expectError(fn()=>$repo->recordMerchantSettlement($caseOne, $merchant, 'pending', $date, null, 'Queued manual update', $actor), 'merchant_bulk_cycle_linked');
check($repo->bulkMerchantCycle($cycleId)['projection_status'] === 'pending', 'Queued manual update leaves the bulk cycle intact');
check((int) $db->query('SELECT COUNT(*) FROM merchant_settlement_history')->fetchColumn() === 2, 'One history row per case');
check($service->candidates($bearer, ['merchant_id'=>$merchant])['items'] === [], 'Settled cases disappear even while shadow status is pending');
expectError(fn()=>$service->create($actor, $bearer, $create, 'merchant-fixture-another'), 'merchant_cycle_ineligible');
expectError(fn()=>$service->create($actor, $bearer, array_replace($create, ['description'=>'Different']), 'merchant-fixture-key'), 'idempotency_conflict');
$http->projectionAvailable = true;
$result = $service->create($actor, $bearer, $create, 'merchant-fixture-key');
check($result['replayed'] && $result['cycle']['id'] === $cycleId && $result['cycle']['projection_status'] === 'synced', 'A retry returns the same cycle and repairs projection');
check($repo->bulkMerchantCycle($cycleId)['projection_status'] === 'synced' && $http->projectionCalls === 2, 'Successful projection status persisted');
check($service->retry($cycleId, $actor)['projection_status'] === 'synced' && $http->projectionCalls === 2, 'Confirmed projection is not repeated');
check((int) $db->query('SELECT COUNT(*) FROM settlement_cycles')->fetchColumn() === 1, 'Only one Finance cycle was created');

echo "Finance merchant bulk cycle tests passed.\n";
