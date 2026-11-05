<?php
declare(strict_types=1);

use Babanoell\Loans\Repository\PdoLoanRepository;
use Babanoell\Loans\Service\CaseWorkflowService;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $path = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require_once $path;
});

function receiptCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function receiptRejects(string $exceptionClass, callable $operation): void
{
    try {
        $operation();
    } catch (Throwable $error) {
        if ($error instanceof $exceptionClass) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$exceptionClass);
}

$source = (string) file_get_contents($root.'/public/index.php');
$start = strpos($source, '/document-receipt$#');
receiptCheck($start !== false, 'Document receipt route is registered.');
$end = strpos($source, '/bank-review$#', $start);
receiptCheck($end !== false, 'Document receipt dispatch boundary is available.');
$route = substr($source, $start, $end - $start);
foreach (['$loadCase($m[1])', "$"."require('loans.requests.document_receipt')", "array_key_exists('received_at', \$input)", '!$isPlatformAdmin',
    "!in_array('operations_expert', \$roles, true)", "JsonResponse::error(403, 'document_receipt_date_denied'", "JsonResponse::error(409, 'document_receipt_conflict'",
    "JsonResponse::ok(['request' => \$updated])"] as $guard) {
    receiptCheck(str_contains($route, $guard), 'Missing document receipt route contract: '.$guard);
}

final class ReceiptFixturePdo extends PDO
{
    public ?Closure $beforeNextTransaction = null;
    public int $lockedReads = 0;
    public bool $sqlite = false;

    public function beginTransaction(): bool
    {
        $hook = $this->beforeNextTransaction;
        $this->beforeNextTransaction = null;
        if ($hook !== null) $hook();
        return parent::beginTransaction();
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_ends_with($query, ' FOR UPDATE')) {
            receiptCheck($this->inTransaction(), 'The receipt row must be read under a transaction lock.');
            $this->lockedReads++;
            if ($this->sqlite) $query = substr($query, 0, -strlen(' FOR UPDATE'));
        }
        return parent::prepare($query, $options);
    }
}

/** @return array{ReceiptFixturePdo,PDO} The fixture and competing writer connections. */
function openReceiptFixture(string $root): array
{
    $options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
    $dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
    $user = getenv('BABANOELL_TEST_MARIADB_USER');
    $password = getenv('BABANOELL_TEST_MARIADB_PASSWORD');
    if ($dsn === false && $user === false && $password === false) {
        if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            echo "[SKIP] Enable pdo_sqlite to run the receipt transaction cases.\n";
            exit(0);
        }
        $db = new ReceiptFixturePdo('sqlite::memory:', options: $options);
        $db->sqlite = true;
        return [$db, $db];
    }
    receiptCheck($dsn !== false && $user !== false && trim($user) !== '' && $password !== false,
        'Set all three BABANOELL_TEST_MARIADB_* variables with a non-empty user to enable MariaDB.');

    // Use the same allowlist, reconstructed DSN and schema lock as the cycle projection fixture.
    $invalidDsn = 'MariaDB fixture requires host=127.0.0.1, an explicit TCP port, and a babanoell_fixture_* database.';
    receiptCheck(str_starts_with($dsn, 'mysql:'), $invalidDsn);
    $settings = [];
    foreach (explode(';', rtrim(substr($dsn, strlen('mysql:')), ';')) as $part) {
        [$key, $value] = array_pad(explode('=', $part, 2), 2, '');
        receiptCheck(in_array($key, ['host', 'port', 'dbname', 'charset'], true) && !isset($settings[$key]), $invalidDsn);
        $settings[$key] = $value;
    }
    $port = $settings['port'] ?? '';
    $schema = $settings['dbname'] ?? '';
    receiptCheck(($settings['host'] ?? '') === '127.0.0.1' && preg_match('/^[0-9]{1,5}$/D', $port) === 1
        && (int) $port > 0 && (int) $port <= 65535 && preg_match('/^babanoell_fixture_[a-zA-Z0-9_]{1,46}$/D', $schema) === 1
        && ($settings['charset'] ?? 'utf8mb4') === 'utf8mb4', $invalidDsn);
    receiptCheck(in_array('mysql', PDO::getAvailableDrivers(), true), 'Enable pdo_mysql for the MariaDB fixture.');
    $safeDsn = sprintf('mysql:host=127.0.0.1;port=%d;dbname=%s;charset=utf8mb4', (int) $port, $schema);
    $options[PDO::ATTR_EMULATE_PREPARES] = false;
    $db = new ReceiptFixturePdo($safeDsn, $user, $password, $options);
    receiptCheck($db->query('SELECT DATABASE()')->fetchColumn() === $schema, 'MariaDB selected a different database.');
    $lock = $db->prepare('SELECT GET_LOCK(?, 0)');
    $lock->execute([hash('sha256', 'merchant-bulk-cycle:'.$schema)]);
    receiptCheck((int) $lock->fetchColumn() === 1, 'MariaDB fixture schema is already in use.');
    $empty = $db->query(<<<'SQL'
        SELECT NOT (
            EXISTS (SELECT 1 FROM information_schema.tables WHERE table_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.triggers WHERE trigger_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.routines WHERE routine_schema = DATABASE())
            OR EXISTS (SELECT 1 FROM information_schema.events WHERE event_schema = DATABASE())
        )
        SQL);
    receiptCheck((int) $empty->fetchColumn() === 1, 'Use a dedicated empty MariaDB fixture schema.');
    $db->exec("SET time_zone = '+00:00'");
    foreach ([
        '202608260001_create_installment_plans_table.php',
        '202608260002_create_installment_plan_versions_table.php',
        '202608260003_create_calculation_runs_table.php',
        '202608260004_create_loan_requests_table.php',
        '202608260006_create_loan_request_events_table.php',
        '202609260001_extend_core_entities.php',
        '202609260003_create_workflow_communication_core.php',
        '202609260008_complete_case_workflow.php',
        '202609290001_complete_plan_engine.php',
    ] as $file) {
        $migration = require $root.'/database/migrations/'.$file;
        receiptCheck($migration instanceof \Babanoell\Loans\Database\Migration, 'Invalid Loans fixture migration: '.$file);
        $migration->up($db);
    }
    $writer = new PDO($safeDsn, $user, $password, $options);
    receiptCheck($writer->query('SELECT DATABASE()')->fetchColumn() === $schema, 'MariaDB writer selected a different database.');
    $writer->exec("SET time_zone = '+00:00'");
    return [$db, $writer];
}

[$pdo, $writer] = openReceiptFixture($root);
$isSqlite = $pdo->sqlite;
if ($isSqlite) $pdo->exec(<<<'SQL'
CREATE TABLE loan_requests (id TEXT PRIMARY KEY, plan_id TEXT DEFAULT 'plan', plan_version_id TEXT DEFAULT 'version', calculation_run_id TEXT, status TEXT DEFAULT 'under_review', document_receipt_status TEXT NOT NULL, document_received_at TEXT, document_receipt_note TEXT, document_received_by_user_id TEXT, row_version INTEGER NOT NULL);
CREATE TABLE installment_plans (id TEXT PRIMARY KEY, name TEXT, code TEXT);
CREATE TABLE installment_plan_versions (id TEXT PRIMARY KEY, type TEXT, version INTEGER, settings_json TEXT, required_documents_json TEXT, rules_json TEXT, eligibility_json TEXT);
CREATE TABLE calculation_runs (id TEXT PRIMARY KEY, result_json TEXT, result_hash TEXT);
CREATE TABLE loan_request_events (id TEXT PRIMARY KEY, request_id TEXT, event_type TEXT, actor_user_id TEXT, result TEXT, details_json TEXT);
INSERT INTO installment_plans VALUES ('plan','Fixture plan','TEST');
INSERT INTO installment_plan_versions (id,type,version) VALUES ('version','market',1);
INSERT INTO loan_requests (id,document_receipt_status,document_received_at,document_receipt_note,document_received_by_user_id,row_version) VALUES ('case','received','2026-11-27 14:40:00','نخستین یادداشت','first',1);
SQL);
if (!$isSqlite) {
    $pdo->exec("INSERT INTO installment_plans (id,code,name,type,created_by_user_id) VALUES ('plan','TEST','Fixture plan','market','first')");
    $pdo->exec("INSERT INTO installment_plan_versions (id,plan_id,version,type,settings_json,created_by_user_id) VALUES ('version','plan',1,'market','{}','first')");
    $seed = $pdo->prepare('INSERT INTO loan_requests (id,request_no,created_by_user_id,plan_id,plan_version_id,status,document_receipt_status,document_received_at,document_receipt_note,document_received_by_user_id,row_version) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
    $seed->execute(['case','TEST-RECEIPT','first','plan','version','under_review','received','2026-11-27 14:40:00','نخستین یادداشت','first',1]);
}
$repo = new PdoLoanRepository($pdo);
$workflow = new CaseWorkflowService($repo);
$competingWorkflow = new CaseWorkflowService(new PdoLoanRepository($writer));
$events = static fn (): int => (int) $pdo->query('SELECT COUNT(*) FROM loan_request_events')->fetchColumn();
$storedDate = $isSqlite ? '2026-11-27 14:40:00' : '2026-11-27 14:40:00.000000';
echo '[PASS] Receipt fixture on '.($isSqlite ? 'SQLite' : 'MariaDB with Loans migrations')."\n";

$updated = $workflow->documentReceipt('case', 'first', ['status'=>'missing', 'expected_version'=>'1']);
receiptCheck($updated['document_receipt_status'] === 'missing' && $updated['document_received_at'] === $storedDate
    && $updated['document_receipt_note'] === 'نخستین یادداشت' && (int) $updated['row_version'] === 2 && $events() === 1, 'Status-only request preserves receipt date and note.');
$updated = $workflow->documentReceipt('case', 'ignored', ['status'=>'missing','received_at'=>'۱۴۰۵/۹/۶ ۱۸:۱۰','expected_version'=>2]);
receiptCheck((int) $updated['row_version'] === 2 && $updated['document_received_by_user_id'] === 'first' && $events() === 1, 'Equivalent local date is a no-op.');

$updated = $workflow->documentReceipt('case', 'second', ['status'=>'not_required','received_at'=>'١٤٠٥-٠٩-٠٧','note'=>' یادداشت تازه ']);
receiptCheck($updated['document_received_at'] === '2026-11-27 20:30:00.000000' && $updated['document_receipt_note'] === 'یادداشت تازه'
    && (int) $updated['row_version'] === 3 && $events() === 2, 'Jalali date-only uses Tehran midnight and can coexist with any receipt status.');

$updated = $workflow->documentReceipt('case', 'finance', ['status'=>'received','note'=>'']);
receiptCheck($updated['document_receipt_note'] === null && $updated['document_received_at'] === '2026-11-27 20:30:00.000000'
    && (int) $updated['row_version'] === 4 && $events() === 3, 'Explicit blank note clears the note independently.');
$updated = $workflow->documentReceipt('case', 'second', ['status'=>'received','received_at'=>'2026-11-28T10:25:17.15']);
receiptCheck($updated['document_received_at'] === '2026-11-28 06:55:17.150000' && $events() === 4, 'ISO local timestamp converts to UTC with microseconds.');
foreach (['', null] as $clear) {
    $workflow->documentReceipt('case', 'second', ['status'=>'received','received_at'=>'۱۴۰۵/۰۹/۰۷ ۹:۲۰']);
    $updated = $workflow->documentReceipt('case', 'second', ['status'=>'received','received_at'=>$clear]);
    receiptCheck($updated['document_received_at'] === null && $updated['document_receipt_status'] === 'received', 'Explicit date clears without changing the requested status.');
}
$readVersion = (int) $updated['row_version'];
$readEvents = $events();
foreach ([[], ['status'=>''], ['status'=>['received']], ['status'=>'received','note'=>false],
    ['status'=>'received','expected_version'=>0], ['status'=>'received','expected_version'=>0.5], ['status'=>'received','expected_version'=>true],
    ['status'=>'received','expected_version'=>'9999999999999999999999999']] as $invalid) {
    receiptRejects(InvalidArgumentException::class, fn () => $workflow->documentReceipt('case','second',$invalid));
}
foreach (['۱۴۰۵/۰۷/۳۱', '2026-02-30 08:34', '۱۴۰۵/۰۹/۰۷ ۲۴:۰۰', '2026-11-28T10:61', 123] as $invalidDate) {
    receiptRejects(InvalidArgumentException::class, fn () => $workflow->documentReceipt('case','second',['status'=>'received','received_at'=>$invalidDate]));
}
receiptCheck($events() === $readEvents, 'Validation errors do not write an event.');
$pdo->beforeNextTransaction = fn () => $competingWorkflow->documentReceipt('case','competitor',['status'=>'unreviewed','note'=>'ویرایش همزمان','expected_version'=>$readVersion]);
receiptRejects(DomainException::class, fn () => $workflow->documentReceipt('case','stale',['status'=>'missing','expected_version'=>$readVersion]));
$row = $repo->getRequest('case');
receiptCheck($row['document_receipt_status'] === 'unreviewed' && $row['document_receipt_note'] === 'ویرایش همزمان'
    && (int) $row['row_version'] === $readVersion + 1 && $events() === $readEvents + 1, 'A writer that commits immediately before the lock invalidates the stale edit.');
receiptCheck($pdo->lockedReads >= 10 && !$pdo->inTransaction(), 'All writes use a transaction and the stale transaction is rolled back.');
$pdo->exec($isSqlite
    ? "CREATE TRIGGER reject_receipt_audit BEFORE INSERT ON loan_request_events BEGIN SELECT RAISE(ABORT, 'audit unavailable'); END"
    : "CREATE TRIGGER reject_receipt_audit BEFORE INSERT ON loan_request_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'audit unavailable'");
receiptRejects(PDOException::class, fn () => $workflow->documentReceipt('case','second',['status'=>'received','received_at'=>'2026-11-28T10:25']));
receiptCheck($repo->getRequest('case') === $row && $events() === $readEvents + 1, 'Audit failure rolls back the document receipt update.');

echo "[PASS] Document receipt route contract, Jalali and ISO dates, preserve and clear, no-op audit, stale writer and rollback\n";
