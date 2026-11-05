<?php
declare(strict_types=1);

use Babanoell\Loans\Repository\PdoLoanRepository;
use Babanoell\Loans\Service\CaseWorkflowService;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $name) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($name, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\','/',substr($name,strlen($prefix))).'.php';
    if (is_file($file)) require $file;
});

function verifyProjection(bool $matches, string $message): void
{
    if (!$matches) throw new RuntimeException($message);
}

function rejectProjection(string $type, callable $test): void
{
    try { $test(); } catch (Throwable $error) {
        if ($error instanceof $type) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$type);
}

final class PaymentProjectionPdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace([' FOR UPDATE', 'NOW(6)'], ['', 'CURRENT_TIMESTAMP'], $query), $options);
    }
}

$dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
$user = getenv('BABANOELL_TEST_MARIADB_USER');
$password = getenv('BABANOELL_TEST_MARIADB_PASSWORD');
$mariaDb = $dsn !== false || $user !== false || $password !== false;
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
if ($mariaDb) {
    verifyProjection(is_string($dsn) && preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{0,4});dbname=(babanoell_fixture_[a-z0-9_]{1,46})(?:;charset=utf8mb4)?$/D', $dsn, $matches)
        && (int) $matches[1] <= 65535 && is_string($user) && $user !== '' && is_string($password), 'Use a dedicated loopback MariaDB fixture.');
    $pdo = new PDO('mysql:host=127.0.0.1;port='.$matches[1].';dbname='.$matches[2].';charset=utf8mb4', $user, $password, $options + [PDO::ATTR_EMULATE_PREPARES=>false]);
    verifyProjection($pdo->query('SELECT DATABASE()')->fetchColumn() === $matches[2] && $pdo->query('SHOW TABLES')->fetchColumn() === false, 'Use an empty fixture database.');
} else {
    $pdo = new PaymentProjectionPdo('sqlite::memory:', options: $options);
}
$engine = $mariaDb ? ' ENGINE=InnoDB' : '';
foreach ([
    "CREATE TABLE loan_requests (id VARCHAR(26) PRIMARY KEY, plan_id VARCHAR(26) DEFAULT 'plan', plan_version_id VARCHAR(26) DEFAULT 'version', calculation_run_id VARCHAR(26), status VARCHAR(32) DEFAULT 'under_review', financier_payment_status VARCHAR(32) DEFAULT 'unreviewed', financier_payment_note VARCHAR(1000), financier_payment_updated_at DATETIME(6), financier_payment_updated_by_user_id VARCHAR(26), row_version INTEGER NOT NULL DEFAULT 1)",
    'CREATE TABLE installment_plans (id VARCHAR(26) PRIMARY KEY, name VARCHAR(50), code VARCHAR(50))',
    'CREATE TABLE installment_plan_versions (id VARCHAR(26) PRIMARY KEY, type VARCHAR(32), version INTEGER, settings_json TEXT, required_documents_json TEXT, rules_json TEXT, eligibility_json TEXT)',
    'CREATE TABLE calculation_runs (id VARCHAR(26) PRIMARY KEY, result_json TEXT, result_hash TEXT)',
    'CREATE TABLE loan_request_events (id VARCHAR(26) PRIMARY KEY, request_id VARCHAR(26), event_type VARCHAR(100), actor_user_id VARCHAR(26), result VARCHAR(24), details_json JSON)',
    'CREATE TABLE financier_payment_history (id VARCHAR(26) PRIMARY KEY, request_id VARCHAR(26), status VARCHAR(32), note VARCHAR(1000), actor_user_id VARCHAR(26))',
] as $sql) $pdo->exec($sql.$engine);
$pdo->exec("INSERT INTO installment_plans(id,name,code) VALUES ('plan','Fixture','fixture')");
$pdo->exec("INSERT INTO installment_plan_versions(id,type,version) VALUES ('version','market',1)");
$id = str_repeat('a',26);
$actor = str_repeat('b',26);
$payment = str_repeat('c',26);
$pdo->prepare('INSERT INTO loan_requests(id) VALUES (?)')->execute([$id]);
$repo = new PdoLoanRepository($pdo);
$service = new CaseWorkflowService($repo);
$count = static fn(string $table): int => (int) $pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
$set = static fn(int $version, string $status, string $note = '', ?string $ownerId = null): array => $service->financierPayment($id,$actor,$status,$note,$ownerId ?? $payment,$version);
$first = $set(1,'paid',' first note ');
verifyProjection($first['financier_payment_status'] === 'paid' && $first['financier_payment_note'] === 'first note' && (int) $first['row_version'] === 2, 'Project Finance’s normalized status and note.');
verifyProjection($set(1,'paid','first note') === $first && $count('financier_payment_history') === 1 && $count('loan_request_events') === 1, 'An exact projection retry adds no history or audit event.');
rejectProjection(DomainException::class, fn()=>$set(1,'paid','different note'));
$second = $set(2,'not_paid');
rejectProjection(DomainException::class, fn()=>$set(1,'paid','first note'));
rejectProjection(DomainException::class, fn()=>$set(3,'not_paid','',str_repeat('d',26)));
verifyProjection($repo->getRequest($id) === $second && $count('financier_payment_history') === 2, 'Stale or unrelated Finance results preserve the current case.');
verifyProjection($set(3,'not_paid') === $second && $count('financier_payment_history') === 2 && $count('loan_request_events') === 3, 'A newer unchanged payment advances the Finance watermark without adding payment history.');
verifyProjection($set(3,'not_paid') === $second && $count('loan_request_events') === 3, 'Repeated watermark adds no audit event.');
rejectProjection(DomainException::class, fn()=>$set(2,'not_paid'));

$pdo->exec($mariaDb
    ? "CREATE TRIGGER fail_payment_projection_audit BEFORE INSERT ON loan_request_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit unavailable'"
    : "CREATE TRIGGER fail_payment_projection_audit BEFORE INSERT ON loan_request_events BEGIN SELECT RAISE(ABORT,'Audit unavailable'); END");
rejectProjection(PDOException::class, fn()=>$set(4,'unreviewed'));
verifyProjection($repo->getRequest($id) === $second && $count('financier_payment_history') === 2 && $count('loan_request_events') === 3, 'Audit failure rolls back the projection and payment history.');
$pdo->exec('DROP TRIGGER fail_payment_projection_audit');
$fourth = $set(4,'unreviewed');
verifyProjection($fourth['financier_payment_status'] === 'unreviewed' && $count('financier_payment_history') === 3 && $count('loan_request_events') === 4, 'The same Finance result can complete after a rollback.');

$route = file_get_contents($root.'/public/index.php');
verifyProjection(str_contains($route, "\$require('loans.requests.finance')") && str_contains($route, "\$currentVersion > \$paymentVersion")
    && str_contains($route, "completeWorkflowCode(\$m[1], 'finance_review'") && str_contains($route, "'request.financier_payment.updated'"), 'The route preserves authorization, current owner version checks and task reconciliation.');
echo '[PASS] Loans ordered payment projection, no duplicate history, stale response rejection, and rollback on '.($mariaDb ? 'MariaDB' : 'SQLite').".\n";
