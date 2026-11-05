<?php
declare(strict_types=1);

use Babanoell\Loans\Platform\PayloadAuth;
use Babanoell\Loans\Platform\RequestContext;
use Babanoell\Loans\Platform\ServiceAuth;
use Babanoell\Loans\Repository\PdoLoanRepository;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) require_once $file;
});

function verify(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function expectException(string $type, callable $operation): void
{
    try {
        $operation();
    } catch (Throwable $exception) {
        if ($exception instanceof $type) return;
        throw $exception;
    }
    throw new RuntimeException('Expected '.$type);
}

$path = '/api/v1/admin/finance-shadow/merchant-cycle-project';
$source = file_get_contents($root.'/public/index.php');
$guard = strpos($source, "if((\$serviceAuth['authenticated']??false)!==true||\\Babanoell\\Loans\\Platform\\RequestContext::callerService()!=='finance')");
$routeStart = strpos($source, "if (\$path === '".$path."' && \$method === 'POST')");
verify($guard !== false && $routeStart !== false && $guard < $routeStart, 'Route must be behind the signed Finance guard');
$nextRoute = strpos($source, '/api/v1/admin/finance-shadow/bank-cycle-project', $routeStart);
verify($nextRoute !== false, 'Route is not within the expected Finance dispatch block');
$route = substr($source, $routeStart, $nextRoute - $routeStart);
$payloadHeader = strpos($route, 'X-Noel-Payload-Signature');
$repositoryWrite = strpos($route, '->projectMerchantCycle(');
verify($payloadHeader !== false && $repositoryWrite !== false && $payloadHeader < $repositoryWrite, 'Body signature must precede repository write');
verify(str_contains($route, 'array_is_list($requestIds)') && str_contains($route, 'count(array_unique($requestIds))'), 'Request IDs must be a unique list');
verify(str_contains($route, "JsonResponse::error(409, 'merchant_cycle_projection_conflict'") && str_contains($route, "['projection'=>\$projection]"), 'Route result contract changed');

$cycle = str_repeat('c', 26);
$otherCycle = str_repeat('d', 26);
$actor = str_repeat('1', 26);
$merchant = str_repeat('a', 26);
$otherMerchant = str_repeat('b', 26);
$date = '2026-11-28';
$a = str_repeat('0', 25).'1';
$b = str_repeat('0', 25).'2';
$secret = 'isolated-merchant-projection-test-only';
$requestId = RequestContext::initialize('merchant_projection_fixture');
$body = json_encode(['cycle_id'=>$cycle, 'actor_user_id'=>$actor, 'merchant_id'=>$merchant,
    'settlement_date'=>$date, 'request_ids'=>[$b,$a]], JSON_THROW_ON_ERROR);
$headers = ServiceAuth::outbound('finance', 'POST', $path, $body, $secret);
$timestamp = $headers[ServiceAuth::HEADER_TIMESTAMP];
$signature = $headers[ServiceAuth::HEADER_SIGNATURE];
$verified = ServiceAuth::verify('finance', $timestamp, $signature, 'POST', $path, $body, $secret);
verify($verified['authenticated'] && $verified['service'] === 'finance', 'Finance signature should authenticate');
verify(!ServiceAuth::verify('finance', null, null, 'POST', $path, $body, $secret)['authenticated'], 'Unsigned claims must not authenticate');
verify(!ServiceAuth::verify('panel', $timestamp, $signature, 'POST', $path, $body, $secret)['authenticated'], 'A signature cannot be reused as another service');
$panelHeaders = ServiceAuth::outbound('panel', 'POST', $path, $body, $secret);
$panel = ServiceAuth::verify('panel', $panelHeaders[ServiceAuth::HEADER_TIMESTAMP], $panelHeaders[ServiceAuth::HEADER_SIGNATURE], 'POST', $path, $body, $secret);
verify($panel['authenticated'] && $panel['service'] === 'panel', 'An independently signed Panel request stays outside the Finance-only guard');
$original = PayloadAuth::sign('finance', $timestamp, $requestId, 'POST', $path, $body, $secret);
$changed = PayloadAuth::sign('finance', $timestamp, $requestId, 'POST', $path, str_replace($date, '2026-11-29', $body), $secret);
verify(!hash_equals($original, $changed), 'A changed request body must fail the payload signature check');
$signedPayload = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
echo "[PASS] Finance-only route, payload signature and response contract\n";

// The opt-in keeps the repository's SELECT ... FOR UPDATE intact on MariaDB.
final class ProjectionTestPdo extends PDO
{
    public ?Closure $beforeNextTransaction = null;
    public bool $sqlite = false;

    public function beginTransaction(): bool
    {
        $callback = $this->beforeNextTransaction;
        $this->beforeNextTransaction = null;
        if ($callback !== null) $callback();
        return parent::beginTransaction();
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_ends_with($query, ' FOR UPDATE')) {
            verify($this->inTransaction(), 'A row lock must be acquired inside its transaction');
            if ($this->sqlite) $query = substr($query, 0, -strlen(' FOR UPDATE'));
        }
        return parent::prepare($query, $options);
    }
}

/** @return array{ProjectionTestPdo,PDO} The fixture and the competing writer connections. */
function openProjectionFixture(string $root): array
{
    $options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
    $dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
    $user = getenv('BABANOELL_TEST_MARIADB_USER');
    $password = getenv('BABANOELL_TEST_MARIADB_PASSWORD');
    if ($dsn === false && $user === false && $password === false) {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            echo "[SKIP] Enable pdo_sqlite to run the transaction cases\n";
            exit(0);
        }
        $db = new ProjectionTestPdo('sqlite::memory:', options: $options);
        $db->sqlite = true;
        return [$db, $db];
    }
    verify($dsn !== false && $user !== false && trim($user) !== '' && $password !== false,
        'Set all three BABANOELL_TEST_MARIADB_* variables with a non-empty user to enable MariaDB.');

    // Keep this allowlist aligned with the Finance bulk-cycle fixture and rebuild the DSN.
    $invalidDsn = 'MariaDB fixture requires host=127.0.0.1, an explicit TCP port, and a babanoell_fixture_* database.';
    verify(str_starts_with($dsn, 'mysql:'), $invalidDsn);
    $settings = [];
    foreach (explode(';', rtrim(substr($dsn, strlen('mysql:')), ';')) as $part) {
        [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
        verify(in_array($key, ['host', 'port', 'dbname', 'charset'], true) && !isset($settings[$key]), $invalidDsn);
        $settings[$key] = $value;
    }
    $port = $settings['port'] ?? '';
    $schema = $settings['dbname'] ?? '';
    verify(($settings['host'] ?? '') === '127.0.0.1' && preg_match('/^[0-9]{1,5}$/D', $port) === 1
        && (int) $port > 0 && (int) $port <= 65535 && preg_match('/^babanoell_fixture_[a-zA-Z0-9_]{1,46}$/D', $schema) === 1
        && ($settings['charset'] ?? 'utf8mb4') === 'utf8mb4', $invalidDsn);
    verify(in_array('mysql', PDO::getAvailableDrivers(), true), 'Enable pdo_mysql for the MariaDB fixture.');
    $safeDsn = sprintf('mysql:host=127.0.0.1;port=%d;dbname=%s;charset=utf8mb4', (int) $port, $schema);
    $options[PDO::ATTR_EMULATE_PREPARES] = false;
    $db = new ProjectionTestPdo($safeDsn, $user, $password, $options);
    verify($db->query('SELECT DATABASE()')->fetchColumn() === $schema, 'MariaDB selected a different database.');

    // Use the same lock as the Finance fixture and leave it held until this connection closes.
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([hash('sha256', 'merchant-bulk-cycle:'.$schema)]);
    verify((int) $lock->fetchColumn() === 1, 'MariaDB fixture schema is already in use.');
    $empty = $db->query(<<<'SQL'
        SELECT NOT (
            EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.triggers WHERE trigger_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.events WHERE event_schema = DATABASE())
        )
        SQL);
    verify((int) $empty->fetchColumn() === 1, 'Use a dedicated empty MariaDB fixture schema.');
    foreach ([
        '202608260001_create_installment_plans_table.php',
        '202608260002_create_installment_plan_versions_table.php',
        '202608260003_create_calculation_runs_table.php',
        '202608260004_create_loan_requests_table.php',
        '202608260006_create_loan_request_events_table.php',
        '202609260001_extend_core_entities.php',
        '202609260002_create_merchant_core.php',
        '202609260003_create_workflow_communication_core.php',
        '202609260005_create_finance_settlement_core.php',
        '202609260006_create_cooperation_notification_core.php',
        '202609260007_add_access_scope_fields.php',
        '202609260008_complete_case_workflow.php',
        '202609290001_complete_plan_engine.php',
    ] as $file) {
        $migration = require $root.'/database/migrations/'.$file;
        verify($migration instanceof \Babanoell\Loans\Database\Migration, 'Invalid Loans fixture migration: '.$file);
        $migration->up($db);
    }
    $writer = new PDO($safeDsn, $user, $password, $options);
    verify($writer->query('SELECT DATABASE()')->fetchColumn() === $schema, 'MariaDB writer selected a different database.');
    return [$db, $writer];
}

[$pdo, $writer] = openProjectionFixture($root);
$isSqlite = $pdo->sqlite;
if ($isSqlite) $pdo->exec(<<<'SQL'
CREATE TABLE loan_requests (id TEXT PRIMARY KEY, status TEXT NOT NULL, merchant_id TEXT NOT NULL, settlement_status TEXT NOT NULL, settlement_date TEXT, settlement_cycle_id TEXT, settlement_updated_by_user_id TEXT, row_version INTEGER NOT NULL, plan_id TEXT DEFAULT 'plan', plan_version_id TEXT DEFAULT 'plan_version', calculation_run_id TEXT);
CREATE TABLE installment_plans (id TEXT PRIMARY KEY, name TEXT, code TEXT);
CREATE TABLE installment_plan_versions (id TEXT PRIMARY KEY, type TEXT, version INTEGER, settings_json TEXT, required_documents_json TEXT, rules_json TEXT, eligibility_json TEXT);
CREATE TABLE calculation_runs (id TEXT PRIMARY KEY, result_json TEXT, result_hash TEXT);
CREATE TABLE settlement_cycle_items (request_id TEXT PRIMARY KEY, cycle_id TEXT NOT NULL);
CREATE TABLE merchant_settlement_history (id TEXT PRIMARY KEY, request_id TEXT NOT NULL, status TEXT NOT NULL, settlement_date TEXT, cycle_id TEXT, actor_user_id TEXT, note TEXT);
CREATE TABLE loan_request_events (id TEXT PRIMARY KEY, request_id TEXT, event_type TEXT, actor_user_id TEXT, result TEXT, details_json TEXT);
CREATE TABLE integration_outbox (id TEXT PRIMARY KEY, event_type TEXT, aggregate_type TEXT, aggregate_id TEXT, destination TEXT, payload_json TEXT, payload_hash TEXT, status TEXT);
INSERT INTO installment_plans VALUES ('plan','Fixture plan','TEST');
INSERT INTO installment_plan_versions (id, type, version) VALUES ('plan_version','market',1);
SQL);
RequestContext::setCallerService($verified['service']);
$repo = new PdoLoanRepository($pdo);
$writerRepo = new PdoLoanRepository($writer);
if ($isSqlite) {
    $insert = $pdo->prepare('INSERT INTO loan_requests (id,status,merchant_id,settlement_status,settlement_date,settlement_cycle_id,row_version) VALUES (?,?,?,?,?,?,4)');
    $seed = static fn (array $values) => $insert->execute($values);
} else {
    $plan = str_repeat('e', 26);
    $version = str_repeat('f', 26);
    $pdo->prepare("INSERT INTO installment_plans (id,code,name,type,created_by_user_id) VALUES (?,'TEST','Fixture plan','market',?)")->execute([$plan,$actor]);
    $pdo->prepare("INSERT INTO installment_plan_versions (id,plan_id,version,type,settings_json,created_by_user_id) VALUES (?,?,1,'market','{}',?)")->execute([$version,$plan,$actor]);
    $pdo->prepare("INSERT INTO merchants (id,code,name) VALUES (?,'FIXTURE','Fixture merchant')")->execute([$merchant]);
    $pdo->prepare("INSERT INTO settlement_cycles (id,cycle_no,merchant_id,created_by_user_id) VALUES (?,'FIXTURE-LEGACY',?,?)")->execute([$otherCycle,$merchant,$actor]);
    $insert = $pdo->prepare('INSERT INTO loan_requests (id,status,merchant_id,settlement_status,settlement_date,settlement_cycle_id,row_version,request_no,created_by_user_id,plan_id,plan_version_id) VALUES (?,?,?,?,?,?,4,?,?,?,?)');
    $seed = static fn (array $values) => $insert->execute([...$values, $values[0], $actor, $plan, $version]);
}
echo '[PASS] Fixture setup on '.($isSqlite ? 'SQLite' : 'MariaDB with Loans migrations')."\n";
$find = $pdo->prepare('SELECT * FROM loan_requests WHERE id=?');
$row = static function (string $id) use ($find): array {
    $find->execute([$id]);
    return $find->fetch(PDO::FETCH_ASSOC);
};
$counts = static fn (): array => [(int) $pdo->query('SELECT COUNT(*) FROM merchant_settlement_history')->fetchColumn(), (int) $pdo->query('SELECT COUNT(*) FROM loan_request_events')->fetchColumn()];
$reset = static function () use ($pdo, $a, $b): void {
    foreach (['settlement_cycle_items', 'merchant_settlement_history', 'loan_request_events'] as $table) {
        $pdo->prepare('DELETE FROM '.$table.' WHERE request_id IN (?,?)')->execute([$a,$b]);
    }
    $pdo->prepare("DELETE FROM integration_outbox WHERE aggregate_type='loan_request' AND aggregate_id IN (?,?)")->execute([$a,$b]);
    $pdo->prepare('DELETE FROM loan_requests WHERE id IN (?,?)')->execute([$a,$b]);
};

$seed([$a,'granted',$merchant,'pending',$date.' 00:00:00.000000',null]);
$seed([$b,'granted',$merchant,'pending',$date,null]);
$projection = $repo->projectMerchantCycle($signedPayload['cycle_id'], $signedPayload['actor_user_id'], $signedPayload['merchant_id'],
    $signedPayload['settlement_date'], $signedPayload['request_ids']);
verify($projection === ['cycle_id'=>$cycle, 'projected_count'=>2], 'Projection acknowledgement must include all IDs');
foreach ([$a, $b] as $id) {
    $saved = $row($id);
    $storedDate = $isSqlite ? $date : $date.' 00:00:00.000000';
    verify($saved['settlement_status'] === 'settled' && $saved['settlement_date'] === $storedDate && $saved['settlement_cycle_id'] === $cycle, 'Loan state was not fully projected');
    verify($saved['settlement_updated_by_user_id'] === $actor && $saved['row_version'] === 5, 'Actor and row version must be recorded');
    verify($saved['merchant_id'] === $merchant && $saved['status'] === 'granted', 'Projection must preserve merchant and grant state');
}
verify($counts() === [2,2], 'Each changed case requires one history and one event');
$details = json_decode((string) $pdo->query('SELECT details_json FROM loan_request_events LIMIT 1')->fetchColumn(), true, 512, JSON_THROW_ON_ERROR);
verify($details['cycle_id'] === $cycle && $details['request_id'] === $requestId && $details['caller_service'] === 'finance'
    && $details['merchant_id'] === $merchant && $details['settlement_date'] === $date, 'Event must support audit and correlation');
$pdo->prepare('UPDATE loan_requests SET settlement_date=? WHERE id=?')->execute([$date.' 00:00:00.000000',$a]);
verify($repo->projectMerchantCycle($cycle, $actor, $merchant, $date, [$a, $b]) === $projection, 'Retry must return the same acknowledgement');
verify($row($a)['row_version'] === 5 && $row($b)['row_version'] === 5 && $counts() === [2,2], 'Retry must not write rows, events or history');
echo "[PASS] Atomic projection and replay preserve merchant, date, version and audit trail\n";

$conflicts = [
    'merchant changed'=>['granted',$otherMerchant,'pending',$date,null],
    'case no longer granted'=>['under_review',$merchant,'pending',$date,null],
    'different cycle'=>['granted',$merchant,'settled',$date,$otherCycle],
    'same cycle different date'=>['granted',$merchant,'settled','2026-11-29',$cycle],
    'same cycle different state'=>['granted',$merchant,'pending',$date,$cycle],
    'independently settled'=>['granted',$merchant,'settled',$date,null],
    'pending date changed'=>['granted',$merchant,'pending','2026-11-29',null],
    'settlement no longer pending'=>['granted',$merchant,'awaiting_date',$date,null],
    'legacy membership'=>['granted',$merchant,'pending',$date,null],
    'missing case'=>null,
];
foreach ($conflicts as $label=>$state) {
    $reset();
    $seed([$a,'granted',$merchant,'pending',$date,null]);
    if ($state !== null) $seed([$b,...$state]);
    if ($label === 'legacy membership') {
        if ($isSqlite) $pdo->prepare('INSERT INTO settlement_cycle_items VALUES (?,?)')->execute([$b,$otherCycle]);
        else $pdo->prepare('INSERT INTO settlement_cycle_items (request_id,cycle_id,settlement_amount) VALUES (?,?,100.00)')->execute([$b,$otherCycle]);
    }
    expectException(DomainException::class, static fn () => $repo->projectMerchantCycle($cycle, $actor, $merchant, $date, [$b, $a]));
    $saved = $row($a);
    verify($saved['settlement_status'] === 'pending' && $saved['settlement_cycle_id'] === null && $saved['row_version'] === 4 && $counts() === [0,0], 'Partial writes escaped rollback on '.$label);
}
echo "[PASS] Merchant, grant, cycle, date and state conflicts roll back all writes\n";

$reset();
$seed([$a,'granted',$merchant,'pending',$date,null]);
$pdo->beforeNextTransaction = static fn () => $writerRepo->projectMerchantCycle($cycle, $actor, $merchant, $date, [$a]);
expectException(DomainException::class, static fn () => $repo->recordMerchantSettlement($a, 'pending', $date, null, 'Stale Finance response', $actor));
$afterBulk = $row($a);
verify($afterBulk['settlement_status'] === 'settled' && $afterBulk['settlement_cycle_id'] === $cycle && $afterBulk['row_version'] === 5, 'Delayed individual request overwrote the committed projection');
foreach ([['settled', $date, $otherCycle], ['settled', '2026-11-29', $cycle]] as [$state, $day, $incomingCycle]) {
    expectException(DomainException::class, static fn () => $repo->recordMerchantSettlement($a, $state, $day, $incomingCycle, '', $actor));
}
$replay = $repo->recordMerchantSettlement($a, 'settled', $date.' 00:00:00', $cycle, 'Retry', $otherMerchant);
verify($replay['settlement_cycle_id'] === $cycle && $row($a) === $afterBulk && $counts() === [1,1], 'A matching individual replay must preserve the settled projection and its audit trail');
verify((int) $pdo->query('SELECT COUNT(*) FROM integration_outbox')->fetchColumn() === 0, 'The delayed writes must not enqueue another settlement');
echo "[PASS] Delayed individual writes preserve the committed bulk settlement\n";

$reset();
$seed([$a,'granted',$merchant,'awaiting_date',null,null]);
$manual = $repo->recordMerchantSettlement($a, 'settled', $date, null, 'Legacy manual settlement', $actor);
verify($manual['settlement_status'] === 'settled' && $manual['settlement_cycle_id'] === null && $manual['row_version'] === 5, 'The unlinked manual settlement must still succeed');
verify($counts() === [1,1] && (int) $pdo->query('SELECT COUNT(*) FROM integration_outbox')->fetchColumn() === 1, 'Manual settlement must still record history, audit and outbox entries');
echo "[PASS] Legacy manual settlement still writes an unlinked record and its audit trail\n";

$reset();
$seed([$a,'granted',$merchant,'pending',$date,null]);
$seed([$b,'granted',$merchant,'pending',$date,null]);
if ($isSqlite) {
    $pdo->exec("CREATE TRIGGER fail_audit BEFORE INSERT ON loan_request_events WHEN NEW.request_id = '$b' BEGIN SELECT RAISE(ABORT, 'Fixture audit failure'); END");
} else {
    $pdo->exec(<<<SQL
        CREATE TRIGGER fail_audit BEFORE INSERT ON loan_request_events FOR EACH ROW
        BEGIN
            IF NEW.request_id = '$b' THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Fixture audit failure';
            END IF;
        END
        SQL);
}
expectException(PDOException::class, static function () use ($repo, $cycle, $actor, $merchant, $date, $a, $b): void {
    try {
        $repo->projectMerchantCycle($cycle, $actor, $merchant, $date, [$b,$a]);
    } catch (PDOException $error) {
        verify(str_contains($error->getMessage(), 'Fixture audit failure'), 'Unexpected database failure');
        throw $error;
    }
});
foreach ([$a,$b] as $id) {
    $saved = $row($id);
    verify($saved['settlement_status'] === 'pending' && $saved['settlement_cycle_id'] === null && $saved['row_version'] === 4,
        'Audit failure must roll back both loan updates');
}
verify($counts() === [0,0], 'Audit failure must roll back both history and audit writes');
echo "[PASS] A second-case audit failure rolls back the whole projection batch\n";

$schedulePath = '/api/v1/admin/finance-shadow/merchant-schedule-project';
$scheduleStart = strpos($source, "if (\$path === '".$schedulePath."' && \$method === 'POST')");
verify($scheduleStart !== false && $guard < $scheduleStart && $scheduleStart < $nextRoute, 'Schedule route must be behind the signed Finance guard');
$scheduleRoute = substr($source, $scheduleStart, $nextRoute - $scheduleStart);
$scheduleSignature = strpos($scheduleRoute, "hash_equals(\$payloadSignature, (string) \$request->header('X-Noel-Payload-Signature'))");
$scheduleWrite = strpos($scheduleRoute, '->projectMerchantSchedule(');
verify($scheduleSignature !== false && $scheduleWrite !== false && $scheduleSignature < $scheduleWrite
    && str_contains($scheduleRoute, '$request->rawBody()'), 'Schedule route must verify the exact signed body before writing');
verify(str_contains($scheduleRoute, 'array_is_list($items)') && str_contains($scheduleRoute, 'isset($caseMerchants[$requestId])')
    && str_contains($scheduleRoute, "JsonResponse::error(409, 'merchant_schedule_projection_conflict'")
    && str_contains($scheduleRoute, "JsonResponse::ok(['projection'=>\$projection])"), 'Schedule validation and result contract changed');
$resetStart = strpos($source, "\$path==='/api/v1/admin/finance-shadow/merchant-reset-sync'");
verify($resetStart !== false, 'Finance reset route is missing');
$resetRoute = substr($source, $resetStart, $routeStart - $resetStart);
verify(str_contains($resetRoute, 'expected_row_version') && str_contains($resetRoute, "JsonResponse::error(409, 'merchant_reset_projection_conflict'"), 'Finance reset must report stale versions');

$schedule = str_repeat('8', 26);
$schedule2 = str_repeat('9', 26);
$lateDate = '2026-11-29';
$scheduleItems = [$b=>$otherMerchant, $a=>$merchant];
$scheduleBody = json_encode([
    'schedule_id'=>$schedule, 'actor_user_id'=>$actor, 'settlement_date'=>$date,
    'items'=>[['request_id'=>$b, 'merchant_id'=>$otherMerchant], ['request_id'=>$a, 'merchant_id'=>$merchant]],
], JSON_THROW_ON_ERROR);
$scheduleHeaders = ServiceAuth::outbound('finance', 'POST', $schedulePath, $scheduleBody, $secret);
$scheduleTimestamp = $scheduleHeaders[ServiceAuth::HEADER_TIMESTAMP];
$scheduleAuth = ServiceAuth::verify('finance', $scheduleTimestamp, $scheduleHeaders[ServiceAuth::HEADER_SIGNATURE], 'POST', $schedulePath, $scheduleBody, $secret);
verify($scheduleAuth['authenticated'] && $scheduleAuth['service'] === 'finance', 'Schedule service signature should authenticate');
verify(!hash_equals(PayloadAuth::sign('finance', $scheduleTimestamp, $requestId, 'POST', $schedulePath, $scheduleBody, $secret),
    PayloadAuth::sign('finance', $scheduleTimestamp, $requestId, 'POST', $schedulePath, str_replace($date, $lateDate, $scheduleBody), $secret)), 'A changed schedule body must fail signature verification');
echo "[PASS] Finance schedule route verifies service identity, exact body, and unique case IDs\n";

// Reuse the failure trigger to prove the durable receipt is rolled back along with case writes.
$reset();
$seed([$a,'granted',$merchant,'awaiting_date',null,null]);
$seed([$b,'granted',$otherMerchant,'not_started',null,null]);
expectException(PDOException::class, static fn () => $repo->projectMerchantSchedule($schedule, $actor, $date, $scheduleItems));
verify($row($a)['settlement_status'] === 'awaiting_date' && $row($b)['settlement_status'] === 'not_started'
    && $row($a)['row_version'] === 4 && $row($b)['row_version'] === 4 && $counts() === [0,0], 'Audit failure must roll back the schedule receipt, history, and case updates');
$pdo->exec('DROP TRIGGER fail_audit');
$scheduleAck = ['schedule_id'=>$schedule, 'projected_count'=>2];
verify($repo->projectMerchantSchedule($schedule, $actor, $date, $scheduleItems) === $scheduleAck, 'Valid schedule can retry after rollback');
foreach ([$a=>$merchant,$b=>$otherMerchant] as $id=>$expectedMerchant) {
    $saved = $row($id);
    verify($saved['settlement_status'] === 'pending' && substr($saved['settlement_date'], 0, 10) === $date && $saved['settlement_cycle_id'] === null
        && $saved['merchant_id'] === $expectedMerchant && $saved['status'] === 'granted' && $saved['row_version'] === 5, 'Schedule must preserve ownership and advance settlement only');
}
verify($counts() === [2,3], 'Schedule records one durable receipt, each case event, and each case history');
verify($repo->projectMerchantSchedule($schedule, $actor, $date, array_reverse($scheduleItems, true)) === $scheduleAck
    && $counts() === [2,3], 'Reordered exact retry should leave the audit trail unchanged');
foreach ([[$otherMerchant, $date, $scheduleItems], [$actor, $lateDate, $scheduleItems], [$actor, $date, [$a=>$merchant]], [$actor, $date, [$a=>$otherMerchant,$b=>$otherMerchant]]] as [$incomingActor,$incomingDate,$incomingItems]) {
    expectException(DomainException::class, static fn () => $repo->projectMerchantSchedule($schedule, $incomingActor, $incomingDate, $incomingItems));
}
verify($counts() === [2,3], 'Conflicting reuse of a schedule ID must preserve the original projection');
echo "[PASS] Finance schedule commits across merchants and binds replay to the original actor, date, and case map\n";

$repo->projectMerchantCycle($cycle, $actor, $merchant, $date, [$a]);
$repo->syncMerchantSettlementResetShadow($b, $actor, 'Verified fixture reset', 5);
$afterCycle = $row($a);
$afterReset = $row($b);
$afterChange = $counts();
verify($repo->projectMerchantSchedule($schedule, $actor, $date, $scheduleItems) === $scheduleAck
    && $row($a) === $afterCycle && $row($b) === $afterReset && $counts() === $afterChange,
    'A proved replay must acknowledge its prior commit while preserving a later cycle or reset');
expectException(DomainException::class, static fn () => $repo->projectMerchantSchedule($schedule2, $actor, $date, $scheduleItems));
verify($row($a) === $afterCycle && $row($b) === $afterReset, 'An unknown schedule cannot adopt a linked cycle');
verify($repo->syncMerchantSettlementResetShadow($b, $actor, 'Verified fixture retry', 5) === ['synced'=>true,'already_current'=>true], 'A reset may repeat after it already applied');
$repo->projectMerchantSchedule($schedule2, $actor, $lateDate, [$b=>$otherMerchant]);
$newSchedule = $row($b);
expectException(DomainException::class, static fn () => $repo->syncMerchantSettlementResetShadow($b, $actor, 'Delayed fixture reset', 5));
verify($repo->projectMerchantSchedule($schedule, $actor, $date, $scheduleItems) === $scheduleAck && $row($b) === $newSchedule,
    'Old schedules and delayed resets must preserve a newer date');
echo "[PASS] Durable schedule acknowledgement preserves later settlement, reset, and rescheduling\n";

$individualStart = strpos($source, '/merchant-settlement$#');
$individualEnd = strpos($source, '/financier-payment$#', $individualStart);
$individualRoute = substr($source, $individualStart, $individualEnd - $individualStart);
$versionCapture = strpos($individualRoute, "\$loan['row_version']");
$financeCall = strpos($individualRoute, '$financeClient->merchantSettlement(');
verify($individualStart !== false && $individualEnd !== false && $versionCapture !== false && $financeCall !== false && $versionCapture < $financeCall
    && str_contains($individualRoute, "\$b['note'] ?? ''), \$expectedVersion") && str_contains($individualRoute, "JsonResponse::error(409,'merchant_settlement_conflict',"),
    'The individual route must capture the Loans version before Finance and report a stale result as a conflict');
$reset();
$seed([$a,'granted',$merchant,'awaiting_date',null,null]);
$beforeFinance = (int) $row($a)['row_version'];
$raceSchedule = str_repeat('4', 26);
$pdo->beforeNextTransaction = static fn () => $writerRepo->projectMerchantSchedule($raceSchedule, $actor, $date, [$a=>$merchant]);
$workflow = new \Babanoell\Loans\Service\CaseWorkflowService($repo);
expectException(DomainException::class, static fn () => $workflow->merchantSettlement($a, $actor, 'awaiting_date', null, null, 'Older Finance result', $beforeFinance));
$newer = $row($a);
$baseline = $counts();
verify($newer['settlement_status'] === 'pending' && substr($newer['settlement_date'], 0, 10) === $date && $newer['row_version'] === $beforeFinance + 1,
    'A delayed individual Finance result must preserve the newer schedule');
$match = $workflow->merchantSettlement($a, $actor, 'pending', $date, null, 'Matching Finance result', $beforeFinance);
verify((int) $match['row_version'] === $beforeFinance + 1 && $row($a) === $newer && $counts() === $baseline
    && (int) $pdo->query('SELECT COUNT(*) FROM integration_outbox')->fetchColumn() === 0,
    'A matching stale Finance result must leave row version, audit, history, and outbox unchanged');
$updated = $workflow->merchantSettlement($a, $actor, 'pending', $lateDate, null, 'Current Finance update', (int) $newer['row_version']);
verify(substr($updated['settlement_date'], 0, 10) === $lateDate && (int) $updated['row_version'] === $beforeFinance + 2
    && $counts() === [$baseline[0] + 1, $baseline[1] + 1], 'A Finance result based on the current version must apply normally');
echo "[PASS] Stale individual settlement preserves a newer schedule, and a matching replay writes nothing\n";

// Use fresh IDs for additional schedule variants. The batch receipts deliberately survive $reset().
$reset();
$pendingSchedule = str_repeat('7', 26);
$seed([$a,'granted',$merchant,'pending',$date.' 00:00:00.000000',null]);
$pending = $row($a);
$baseline = $counts();
verify($repo->projectMerchantSchedule($pendingSchedule, $actor, $date, [$a=>$merchant]) === ['schedule_id'=>$pendingSchedule,'projected_count'=>1]
    && $row($a) === $pending && $counts() === [$baseline[0], $baseline[1] + 1], 'Matching pending dates should record a receipt without changing the case or its history');
$invalidSchedule = str_repeat('6', 26);
foreach ([
    'different merchant'=>['granted',$otherMerchant,'awaiting_date',null,null],
    'not granted'=>['under_review',$merchant,'awaiting_date',null,null],
    'conflicting pending date'=>['granted',$merchant,'pending',$lateDate,null],
    'already dated'=>['granted',$merchant,'awaiting_date',$date,null],
    'settled without cycle'=>['granted',$merchant,'settled',$date,null],
    'linked cycle'=>['granted',$merchant,'awaiting_date',null,$otherCycle],
    'legacy link'=>['granted',$merchant,'awaiting_date',null,null],
    'missing'=>null,
] as $label=>$state) {
    $reset();
    $seed([$a,'granted',$merchant,'awaiting_date',null,null]);
    if ($state !== null) $seed([$b,...$state]);
    if ($label === 'legacy link') {
        if ($isSqlite) $pdo->prepare('INSERT INTO settlement_cycle_items VALUES (?,?)')->execute([$b,$otherCycle]);
        else $pdo->prepare('INSERT INTO settlement_cycle_items (request_id,cycle_id,settlement_amount) VALUES (?,?,100.00)')->execute([$b,$otherCycle]);
    }
    $unchanged = $row($a);
    $baseline = $counts();
    expectException(DomainException::class, static fn () => $repo->projectMerchantSchedule($invalidSchedule, $actor, $date, [$b=>$merchant,$a=>$merchant]));
    verify($row($a) === $unchanged && $counts() === $baseline, 'Invalid schedule must not change eligible cases or record a receipt: '.$label);
}
echo "[PASS] Merchant schedule checks eligibility, legacy membership, and conflicting dates atomically\n";

if ($isSqlite) {
    $reset();
    $zeroDateSchedule = str_repeat('5', 26);
    $seed([$a,'granted',$merchant,'awaiting_date','0000-00-00 00:00:00.000000',null]);
    verify($repo->projectMerchantSchedule($zeroDateSchedule, $actor, $date, [$a=>$merchant]) === ['schedule_id'=>$zeroDateSchedule,'projected_count'=>1]
        && substr($row($a)['settlement_date'], 0, 10) === $date, 'Legacy zero dates should be treated as unassigned.');
    echo "[PASS] Legacy zero date can be assigned a real settlement date\n";
}
