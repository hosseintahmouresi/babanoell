<?php
declare(strict_types=1);

use Babanoell\Finance\App\Config;
use Babanoell\Finance\Http\DocumentsClient;
use Babanoell\Finance\Http\HttpResponse;
use Babanoell\Finance\Http\HttpTransportInterface;
use Babanoell\Finance\Http\LoansClient;
use Babanoell\Finance\Http\PartnersClient;
use Babanoell\Finance\Repository\PdoFinanceRepository;
use Babanoell\Finance\Service\FinanceService;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $name) use ($root): void {
    $prefix = 'Babanoell\\Finance\\';
    if (!str_starts_with($name, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\','/',substr($name,strlen($prefix))).'.php';
    if (is_file($file)) require $file;
});

function verifyPayment(bool $ok, string $message): void
{
    if (!$ok) throw new RuntimeException($message);
}

function rejectPayment(string $type, callable $test, ?string $message = null): void
{
    try { $test(); } catch (Throwable $error) {
        if ($error instanceof $type && ($message === null || $error->getMessage() === $message)) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$type);
}

final class PaymentFixturePdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

final class PaymentFixtureTransport implements HttpTransportInterface
{
    public bool $authorized = true;
    public int $calls = 0;

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        ++$this->calls;
        verifyPayment($method === 'GET' && ($headers['Authorization'] ?? '') === 'Bearer fixture-actor', 'Verify case scope on every submission.');
        return $this->authorized ? new HttpResponse(200, ['data'=>['request'=>['id'=>basename($url),'status'=>'under_review']]]) : new HttpResponse(403, null);
    }
}

$dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
$user = getenv('BABANOELL_TEST_MARIADB_USER');
$password = getenv('BABANOELL_TEST_MARIADB_PASSWORD');
$mariaDb = $dsn !== false || $user !== false || $password !== false;
$options = [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
if ($mariaDb) {
    verifyPayment(is_string($dsn) && preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{0,4});dbname=(babanoell_fixture_[a-z0-9_]{1,46})(?:;charset=utf8mb4)?$/D', $dsn, $matches)
        && (int) $matches[1] <= 65535 && is_string($user) && $user !== '' && is_string($password), 'Use a dedicated loopback MariaDB fixture.');
    $pdo = new PDO('mysql:host=127.0.0.1;port='.$matches[1].';dbname='.$matches[2].';charset=utf8mb4', $user, $password, $options + [PDO::ATTR_EMULATE_PREPARES=>false]);
    verifyPayment($pdo->query('SELECT DATABASE()')->fetchColumn() === $matches[2] && $pdo->query('SHOW TABLES')->fetchColumn() === false, 'Use an empty fixture database.');
    foreach (['202610010001_create_finance_core','202610010003_create_reconciliation_audit'] as $migration) {
        (require $root.'/database/migrations/'.$migration.'.php')->up($pdo);
    }
} else {
    $pdo = new PaymentFixturePdo('sqlite::memory:', options: $options);
    $pdo->exec(<<<'SQL'
CREATE TABLE financier_payments (id TEXT PRIMARY KEY, request_id TEXT UNIQUE, status TEXT, note TEXT, actor_user_id TEXT, source TEXT, row_version INTEGER DEFAULT 1);
CREATE TABLE financier_payment_history (id TEXT PRIMARY KEY, request_id TEXT, status TEXT, note TEXT, actor_user_id TEXT, source TEXT);
CREATE TABLE finance_idempotency (idempotency_key TEXT, operation TEXT, actor_user_id TEXT, response_json TEXT, expires_at TEXT, PRIMARY KEY(idempotency_key,operation));
CREATE TABLE finance_events (id TEXT PRIMARY KEY, event_type TEXT, aggregate_type TEXT, aggregate_id TEXT, actor_user_id TEXT, result TEXT, request_id TEXT, caller_service TEXT, details_json TEXT, ip_address TEXT, user_agent TEXT);
SQL);
}
$config = new Config('finance', 'test', '127.0.0.1', 3306, 'fixture', 'fixture', '', 'utf8mb4', 'https://identity.test', 'https://loans.test', 'https://partners.test', 'https://documents.test');
$transport = new PaymentFixtureTransport();
$repo = new PdoFinanceRepository($pdo);
$service = new FinanceService($repo, new LoansClient($config,$transport), new PartnersClient($config,$transport), new DocumentsClient($config,$transport));
$actor = str_repeat('a',26);
$case = str_repeat('b',26);
$otherCase = str_repeat('c',26);
$firstKey = 'fixture-payment-first';
$firstInput = ['status'=>' PAID ', 'note'=>' fixture note '];
$count = static fn(string $table): int => (int) $pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn();
$currentStatus = static function () use ($pdo, $case): string {
    $select = $pdo->prepare('SELECT status FROM financier_payments WHERE request_id=?');
    $select->execute([$case]);
    return (string) $select->fetchColumn();
};
$currentVersion = null;
$first = $service->financierPayment($case, 'fixture-actor', $actor, $firstInput, $firstKey, $currentVersion);
$retry = $service->financierPayment($case, 'fixture-actor', $actor, ['status'=>'paid','note'=>'fixture note'], $firstKey, $currentVersion);
verifyPayment($first === $retry && $first['status'] === 'paid' && $currentVersion === 1, 'Same normalized operation must return the stored result.');
verifyPayment($count('financier_payment_history') === 1 && $count('finance_events') === 1 && $count('finance_idempotency') === 1, 'Replay adds no writes.');
rejectPayment(RuntimeException::class, fn()=>$service->financierPayment($case,'fixture-actor',$actor,['status'=>'paid','note'=>'different'],$firstKey), 'idempotency_conflict');
rejectPayment(RuntimeException::class, fn()=>$service->financierPayment($otherCase,'fixture-actor',$actor,$firstInput,$firstKey), 'idempotency_conflict');
rejectPayment(RuntimeException::class, fn()=>$service->financierPayment($case,'fixture-actor',str_repeat('d',26),$firstInput,$firstKey), 'idempotency_conflict');
$transport->authorized = false;
rejectPayment(RuntimeException::class, fn()=>$service->financierPayment($case,'fixture-actor',$actor,$firstInput,$firstKey), 'record_access_denied');
$transport->authorized = true;
$second = $service->financierPayment($case,'fixture-actor',$actor,['status'=>'not_paid'], 'fixture-payment-second', $currentVersion);
verifyPayment((int) $second['row_version'] === 2 && $currentVersion === 2, 'A different operation produces the next Finance version.');
$oldReplay = $service->financierPayment($case,'fixture-actor',$actor,$firstInput,$firstKey,$currentVersion);
verifyPayment($oldReplay === $first && $currentVersion === 2 && $currentStatus() === 'not_paid', 'A superseded replay returns its snapshot and identifies the current version.');
verifyPayment($count('financier_payment_history') === 2 && $count('finance_events') === 2, 'A superseded replay adds no writes.');
$service->financierPayment($case,'fixture-actor',$actor,['status'=>'unreviewed']);
verifyPayment($currentStatus() === 'unreviewed' && $count('finance_idempotency') === 2, 'A legacy blank key still records a payment without reserving a key.');

$pdo->exec($mariaDb
    ? "CREATE TRIGGER fail_financier_payment_audit BEFORE INSERT ON finance_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Audit unavailable'"
    : "CREATE TRIGGER fail_financier_payment_audit BEFORE INSERT ON finance_events BEGIN SELECT RAISE(ABORT,'Audit unavailable'); END");
rejectPayment(PDOException::class, fn()=>$service->financierPayment($otherCase,'fixture-actor',$actor,$firstInput,'fixture-payment-rollback'));
verifyPayment($count('financier_payments') === 1 && $count('financier_payment_history') === 3 && $count('finance_events') === 3
    && $count('finance_idempotency') === 2, 'A failed audit must roll back the payment, history, and key.');
$pdo->exec('DROP TRIGGER fail_financier_payment_audit');
$service->financierPayment($otherCase,'fixture-actor',$actor,$firstInput,'fixture-payment-rollback');
verifyPayment($count('financier_payments') === 2 && $count('finance_idempotency') === 3, 'The rolled-back key can be retried successfully.');
echo '[PASS] Finance payment scope, durable replay, stale version, blank keys and atomic rollback on '.($mariaDb ? 'MariaDB' : 'SQLite').".\n";
