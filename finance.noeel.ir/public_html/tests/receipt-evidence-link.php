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
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Finance\\';
    if (!str_starts_with($class, $prefix)) return;
    $path = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require $path;
});

function receiptCheck(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}

function receiptRejects(string $class, callable $operation, ?string $message = null): void
{
    try { $operation(); }
    catch (Throwable $error) {
        if ($error instanceof $class && ($message === null || str_contains($error->getMessage(), $message))) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$class);
}

final class ReceiptFixturePdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}

final class ReceiptTransport implements HttpTransportInterface
{
    public array $responses = [];
    public array $calls = [];

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        receiptCheck($method === 'GET' && ($headers['Authorization'] ?? '') === 'Bearer fixture-actor', 'Evidence checks forward the actor bearer.');
        $this->calls[] = $url;
        return $this->responses[$url] ?? new HttpResponse(404, null);
    }
}

$dsn = getenv('BABANOELL_TEST_MARIADB_DSN');
$fixtureUser = getenv('BABANOELL_TEST_MARIADB_USER');
$fixturePassword = getenv('BABANOELL_TEST_MARIADB_PASSWORD');
$mariaDb = $dsn !== false || $fixtureUser !== false || $fixturePassword !== false;
if ($mariaDb) {
    $valid = is_string($dsn) && preg_match('/^mysql:host=127\.0\.0\.1;port=([1-9][0-9]{0,4});dbname=(babanoell_fixture_[a-z0-9_]{1,46})(?:;charset=utf8mb4)?$/D', $dsn, $parts);
    receiptCheck($valid && (int)$parts[1] <= 65535 && is_string($fixtureUser) && $fixtureUser !== '' && is_string($fixturePassword), 'Use a dedicated loopback MariaDB fixture.');
    $pdo = new PDO('mysql:host=127.0.0.1;port='.$parts[1].';dbname='.$parts[2].';charset=utf8mb4', $fixtureUser, $fixturePassword,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
    receiptCheck($pdo->query('SELECT DATABASE()')->fetchColumn() === $parts[2] && $pdo->query('SHOW TABLES')->fetchColumn() === false, 'Use an empty MariaDB fixture database.');
    foreach (['202610010002_create_cycles_receipts','202610010003_create_reconciliation_audit'] as $migration) {
        (require $root.'/database/migrations/'.$migration.'.php')->up($pdo);
    }
} else {
    if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) {
        fwrite(STDERR, "Enable pdo_sqlite for the Finance receipt fixture.\n");
        exit(1);
    }
    $pdo = new ReceiptFixturePdo('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $pdo->exec(<<<'SQL'
CREATE TABLE settlement_cycles (id TEXT PRIMARY KEY, status TEXT);
CREATE TABLE settlement_cycle_items (cycle_id TEXT, request_id TEXT);
CREATE TABLE financial_receipts (id TEXT PRIMARY KEY, request_id TEXT, cycle_id TEXT, receipt_type TEXT, amount DECIMAL(20,2), document_id TEXT, external_reference TEXT, submitted_by_user_id TEXT, status TEXT DEFAULT 'pending');
CREATE TABLE finance_idempotency (idempotency_key TEXT, operation TEXT, actor_user_id TEXT, response_json TEXT, expires_at TEXT, PRIMARY KEY (idempotency_key, operation));
CREATE TABLE finance_events (id TEXT PRIMARY KEY, event_type TEXT, aggregate_type TEXT, aggregate_id TEXT, actor_user_id TEXT, result TEXT, request_id TEXT, caller_service TEXT, details_json TEXT, ip_address TEXT, user_agent TEXT);
SQL);
}
$config = new Config('finance', 'test', '127.0.0.1', 3306, 'fixture', 'fixture', '', 'utf8mb4', 'https://identity.test', 'https://loans.test', 'https://partners.test', 'https://documents.test');
$transport = new ReceiptTransport();
$service = new FinanceService(new PdoFinanceRepository($pdo), new LoansClient($config,$transport), new PartnersClient($config,$transport), new DocumentsClient($config,$transport));
$actor = str_repeat('a',26);
$case = str_repeat('b',26);
$otherCase = str_repeat('c',26);
$cycle = str_repeat('d',26);
$otherCycle = str_repeat('e',26);
$doc = str_repeat('f',26);
$docCycle = str_repeat('1',26);
$docMixed = str_repeat('2',26);
$docBad = str_repeat('3',26);
if ($mariaDb) {
    $pdo->prepare("INSERT INTO settlement_cycles (id,cycle_no,merchant_id,created_by_user_id,status) VALUES (?, 'SAMPLE-1', ?, ?, 'open'), (?, 'SAMPLE-2', ?, ?, 'closed')")
        ->execute([$cycle,$actor,$actor,$otherCycle,$actor,$actor]);
    $pdo->prepare('INSERT INTO settlement_cycle_items (cycle_id,request_id,settlement_amount) VALUES (?,?,0)')->execute([$cycle,$case]);
} else {
    $pdo->prepare("INSERT INTO settlement_cycles (id,status) VALUES (?, 'open'), (?, 'closed')")->execute([$cycle,$otherCycle]);
    $pdo->prepare('INSERT INTO settlement_cycle_items (cycle_id,request_id) VALUES (?,?)')->execute([$cycle,$case]);
}
$transport->responses['https://loans.test/api/v1/requests/'.$case] = new HttpResponse(200,['data'=>['request'=>['id'=>$case]]]);
$transport->responses['https://loans.test/api/v1/requests/'.$otherCase] = new HttpResponse(200,['data'=>['request'=>['id'=>$otherCase]]]);
$caseLink = ['entity_type'=>'loan_request','entity_id'=>$case,'relation_code'=>'attachment'];
$cycleLink = ['entity_type'=>'settlement_cycle','entity_id'=>$cycle,'relation_code'=>'attachment'];
$put = static function (string $id, string $type, array $links, string $status='active') use ($transport): void {
    $transport->responses['https://documents.test/api/v1/files/'.$id] = new HttpResponse(200,['data'=>['document'=>[
        'id'=>$id,'document_type'=>$type,'status'=>$status,'links'=>$links,
    ]]]);
};
$put($doc,'transfer_receipt',[$caseLink]);
$put($docCycle,'settlement_receipt',[$cycleLink]);
$put($docMixed,'settlement_receipt',[$cycleLink]);
$submit = static fn(array $data, string $operation='receipt-test-operation') => $service->createReceipt($actor, $data, 'fixture-actor', $operation);
$caseInput = ['request_id'=>$case,'document_id'=>$doc,'amount'=>'123.45'];
$record = $submit($caseInput);
receiptCheck($record['request_id'] === $case && $record['cycle_id'] === null && (float)$record['amount'] === 123.45, 'Case receipt recorded with the requested amount.');
receiptCheck($submit($caseInput) === $record, 'Same key and payload return the exact receipt.');
receiptRejects(RuntimeException::class, fn()=>$submit(array_replace($caseInput,['amount'=>'125'])), 'idempotency_conflict');
receiptRejects(RuntimeException::class, fn()=>$submit($caseInput,'another-receipt-key'), 'قبلاً');
receiptCheck((int)$pdo->query('SELECT COUNT(*) FROM financial_receipts')->fetchColumn() === 1, 'Retries and duplicate keys leave one record.');
receiptCheck((int)$pdo->query('SELECT COUNT(*) FROM finance_events')->fetchColumn() === 1, 'Replay creates no second audit event.');

$cycleRecord = $submit(['cycle_id'=>$cycle,'document_id'=>$docCycle], 'cycle-receipt-key');
receiptCheck($cycleRecord['cycle_id'] === $cycle && $cycleRecord['request_id'] === null, 'Cycle receipt uses evidence from that cycle.');
$mixedRecord = $submit(['request_id'=>$case,'cycle_id'=>$cycle,'document_id'=>$docMixed], 'mixed-receipt-key');
receiptCheck($mixedRecord['cycle_id'] === $cycle && $mixedRecord['request_id'] === $case, 'Cycle evidence may describe a case in that cycle.');
receiptRejects(RuntimeException::class, fn()=>$submit(['request_id'=>$otherCase,'cycle_id'=>$cycle,'document_id'=>$docMixed], 'nonmember-receipt-key'), 'خارج از سیکل');
receiptRejects(InvalidArgumentException::class, fn()=>$submit(['cycle_id'=>$otherCycle,'document_id'=>$docCycle], 'wrong-cycle-key'), 'دیگری');
receiptRejects(InvalidArgumentException::class, fn()=>$submit(['request_id'=>$otherCase,'document_id'=>$doc], 'wrong-case-key'), 'دیگری');
receiptRejects(InvalidArgumentException::class, fn()=>$submit(['request_id'=>$case,'cycle_id'=>$cycle,'document_id'=>$doc], 'wrong-mixed-key'), 'نوع رسید');

$badInput = ['request_id'=>$case,'document_id'=>$docBad];
$put($docBad,'invoice',[$caseLink]);
receiptRejects(InvalidArgumentException::class, fn()=>$submit($badInput));
$put($docBad,'transfer_receipt',[$caseLink],'archived');
receiptRejects(InvalidArgumentException::class, fn()=>$submit($badInput));
$put($docBad,'transfer_receipt',[]);
receiptRejects(InvalidArgumentException::class, fn()=>$submit($badInput));
$put($docBad,'transfer_receipt',[$caseLink,$cycleLink]);
receiptRejects(InvalidArgumentException::class, fn()=>$submit($badInput));
$transport->responses['https://documents.test/api/v1/files/'.$docBad] = new HttpResponse(403, null);
receiptRejects(InvalidArgumentException::class, fn()=>$submit($badInput));
$transport->responses['https://documents.test/api/v1/files/'.$docBad] = $transport->responses['https://documents.test/api/v1/files/'.$doc];
receiptRejects(InvalidArgumentException::class, fn()=>$submit($badInput));
$put($docBad,'transfer_receipt',[$caseLink]);
$transport->responses['https://loans.test/api/v1/requests/'.$case] = new HttpResponse(403, null);
receiptRejects(RuntimeException::class, fn()=>$submit($badInput), 'record_access_denied');
$transport->responses['https://loans.test/api/v1/requests/'.$case] = new HttpResponse(200,['data'=>['request'=>['id'=>$otherCase]]]);
receiptRejects(RuntimeException::class, fn()=>$submit($badInput), 'loans_response_invalid');
$transport->responses['https://loans.test/api/v1/requests/'.$case] = new HttpResponse(200,['data'=>['request'=>['id'=>$case]]]);
receiptCheck((int)$pdo->query('SELECT COUNT(*) FROM financial_receipts')->fetchColumn() === 3, 'Rejected evidence creates no receipts.');

$pdo->exec($mariaDb
    ? "CREATE TRIGGER reject_receipt_audit BEFORE INSERT ON finance_events FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='audit unavailable'"
    : "CREATE TRIGGER reject_receipt_audit BEFORE INSERT ON finance_events BEGIN SELECT RAISE(ABORT,'audit unavailable'); END");
receiptRejects(PDOException::class, fn()=>$submit($badInput,'rollback-receipt-key'));
receiptCheck((int)$pdo->query('SELECT COUNT(*) FROM financial_receipts')->fetchColumn() === 3, 'Audit failure rolls back the receipt.');
$pdo->exec('DROP TRIGGER reject_receipt_audit');
$afterRollback = $submit($badInput,'rollback-receipt-key');
receiptCheck($afterRollback['document_id'] === $docBad, 'Operation and document reservations roll back with the failed receipt.');

echo "[PASS] Receipt evidence scope, cycle membership, actor permissions, idempotency, document uniqueness and atomic rollback\n";
