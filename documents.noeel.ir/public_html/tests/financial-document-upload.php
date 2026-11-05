<?php
declare(strict_types=1);

use Babanoell\Documents\App\Config;
use Babanoell\Documents\Domain\ApiException;
use Babanoell\Documents\Domain\UploadValidator;
use Babanoell\Documents\Http\FinanceClient;
use Babanoell\Documents\Http\HttpResponse;
use Babanoell\Documents\Http\HttpTransportInterface;
use Babanoell\Documents\Http\LoansClient;
use Babanoell\Documents\Repository\PdoDocumentRepository;
use Babanoell\Documents\Security\Principal;
use Babanoell\Documents\Service\DocumentService;
use Babanoell\Documents\Service\EntityAccessService;
use Babanoell\Documents\Storage\PrivateStorage;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Documents\\';
    if (!str_starts_with($class,$prefix)) return;
    $file = $root.'/src/'.str_replace('\\','/',substr($class,strlen($prefix))).'.php';
    if (is_file($file)) require $file;
});

final class FinancialDocumentScopeTransport implements HttpTransportInterface
{
    public array $calls = [];
    public int $status = 200;

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        if ($method !== 'GET' || ($headers['Authorization'] ?? '') !== 'Bearer receipt-fixture') {
            throw new RuntimeException('Receipt upload did not use the actor scope.');
        }
        $this->calls[] = $url;
        $prefix = str_starts_with($url, 'https://loans.test/') ? 'request' : 'cycle';
        return new HttpResponse($this->status, ['data'=>[$prefix=>['id'=>basename($url)]]]);
    }
}

function uploadRejects(string $code, int $status, callable $action): void
{
    try { $action(); }
    catch (ApiException $error) {
        if ($error->errorCode === $code && $error->status === $status) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$code);
}

$pdo = new class extends PDO { public function __construct() {} };
$config = new Config('documents','test','127.0.0.1',3306,'fixture','fixture','','utf8mb4','https://identity.test','https://loans.test',financeBaseUrl:'https://finance.test');
$transport = new FinancialDocumentScopeTransport();
$entityAccess = new EntityAccessService(new LoansClient($config,$transport), null, new FinanceClient($config,$transport));
$storage = (new ReflectionClass(PrivateStorage::class))->newInstanceWithoutConstructor();
$documents = new DocumentService(new PdoDocumentRepository($pdo),$storage,new UploadValidator(),$entityAccess);
$finance = new Principal(str_repeat('a',26),'Fixture',[ 'finance_expert' ],['finance.receipts.manage']);
$uploader = new Principal(str_repeat('b',26),'Fixture',[ 'applicant' ],['documents.upload']);
$case = str_repeat('c',26);
$cycle = str_repeat('d',26);
$upload = fn(Principal $actor, string $entityType, string $entityId, string $documentType) => $documents->authorizeUpload($actor,'receipt-fixture',$entityType,$entityId,['document_type'=>$documentType,'visibility'=>'normal']);
if ($upload($finance,'loan_request',$case,'transfer_receipt')['visibility'] !== 'confidential'
    || $upload($finance,'settlement_cycle',$cycle,'settlement_receipt')['visibility'] !== 'confidential'
    || $transport->calls !== ['https://loans.test/api/v1/requests/'.$case,'https://finance.test/api/v1/cycles/'.$cycle]) {
    throw new RuntimeException('Approved receipt uploads must retain confidentiality and both owner-service scope checks.');
}
uploadRejects('permission_denied',403,fn()=>$upload($uploader,'loan_request',$case,'transfer_receipt'));
uploadRejects('permission_denied',403,fn()=>$upload($uploader,'settlement_cycle',$cycle,'settlement_receipt'));
uploadRejects('receipt_document_entity_mismatch',422,fn()=>$upload($finance,'loan_request',$case,'settlement_receipt'));
uploadRejects('receipt_document_entity_mismatch',422,fn()=>$upload($finance,'settlement_cycle',$cycle,'transfer_receipt'));
uploadRejects('permission_denied',403,fn()=>$upload($finance,'loan_request',$case,'invoice'));
$transport->status = 403;
uploadRejects('entity_access_denied',403,fn()=>$upload($finance,'settlement_cycle',$cycle,'settlement_receipt'));
uploadRejects('entity_access_denied',403,fn()=>$upload($finance,'loan_request',$case,'transfer_receipt'));
echo "[PASS] Financial document upload pairs, permissions and exact owner authorization\n";

$readPdo = new PDO('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$readPdo->exec(<<<'SQL'
CREATE TABLE documents (
    id TEXT PRIMARY KEY, document_type TEXT, category TEXT, label TEXT, visibility TEXT, status TEXT,
    review_status TEXT, current_version INTEGER, owner_user_id TEXT, created_by_user_id TEXT
);
CREATE TABLE document_versions (
    id TEXT PRIMARY KEY, document_id TEXT, version INTEGER, storage_key TEXT, original_name TEXT, mime_type TEXT,
    extension TEXT, size_bytes INTEGER, checksum_sha256 TEXT, uploaded_by_user_id TEXT, uploaded_at TEXT
);
CREATE TABLE document_links (
    document_id TEXT, entity_type TEXT, entity_id TEXT, relation_code TEXT, created_at TEXT
);
SQL);

$transfer = str_repeat('1', 26);
$settlement = str_repeat('2', 26);
$mixedType = str_repeat('3', 26);
$mixedCase = str_repeat('4', 26);
$invoice = str_repeat('5', 26);
$otherCase = str_repeat('e', 26);
$bytes = "%PDF-1.4\nSynthetic receipt fixture\n";
$checksum = hash('sha256', $bytes);
$insertDocument = $readPdo->prepare("INSERT INTO documents VALUES (?, ?, 'fixture', 'Synthetic receipt', 'confidential', 'active', 'pending', 1, ?, ?)");
$insertVersion = $readPdo->prepare("INSERT INTO document_versions VALUES (?, ?, 1, 'receipt.pdf', 'receipt.pdf', 'application/pdf', 'pdf', ?, ?, ?, '2026-01-01')");
$insertLink = $readPdo->prepare("INSERT INTO document_links VALUES (?, ?, ?, 'financial_receipt', ?)");
foreach ([
    [$transfer, 'transfer_receipt', [['loan_request', $case]]],
    [$settlement, 'settlement_receipt', [['settlement_cycle', $cycle]]],
    [$mixedType, 'transfer_receipt', [['loan_request', $case], ['settlement_cycle', $cycle]]],
    [$mixedCase, 'transfer_receipt', [['loan_request', $case], ['loan_request', $otherCase]]],
    [$invoice, 'invoice', [['loan_request', $case]]],
] as [$documentId, $documentType, $links]) {
    $insertDocument->execute([$documentId, $documentType, $uploader->userId, $uploader->userId]);
    $insertVersion->execute(['version-'.$documentId, $documentId, strlen($bytes), $checksum, $uploader->userId]);
    foreach ($links as $index=>[$entityType, $entityId]) {
        $insertLink->execute([$documentId, $entityType, $entityId, sprintf('2026-01-%02d', $index + 1)]);
    }
}

$tempRoot = realpath(sys_get_temp_dir());
if ($tempRoot === false) throw new RuntimeException('Could not resolve the fixture directory.');
$fixtureDir = $tempRoot.DIRECTORY_SEPARATOR.'babanoell-receipt-read-'.bin2hex(random_bytes(8));
if (!mkdir($fixtureDir, 0700)) throw new RuntimeException('Could not create the private receipt fixture.');
try {
    $readStorage = new PrivateStorage($fixtureDir);
    $receiptPath = $fixtureDir.DIRECTORY_SEPARATOR.'receipt.pdf';
    if (file_put_contents($receiptPath, $bytes) !== strlen($bytes)) throw new RuntimeException('Could not write the synthetic receipt.');
    $reader = new DocumentService(new PdoDocumentRepository($readPdo), $readStorage, new UploadValidator(), $entityAccess);
    $reviewer = new Principal($finance->userId, 'Independent finance reviewer', ['finance_expert'], ['finance.receipts.manage', 'documents.download']);
    $ordinaryReader = new Principal(str_repeat('f', 26), 'Ordinary non-owner', [], ['documents.download']);
    $read = fn (Principal $actor, string $documentId): array => $reader->fileForRead($actor, 'receipt-fixture', $documentId);
    $readCases = [$transfer=>'https://loans.test/api/v1/requests/'.$case, $settlement=>'https://finance.test/api/v1/cycles/'.$cycle];

    foreach ($readCases as $documentId=>$ownerUrl) {
        $transport->status = 200;
        $transport->calls = [];
        $result = $read($reviewer, $documentId);
        if ($result['document']['id'] !== $documentId || $result['version']['checksum_sha256'] !== $checksum
            || file_get_contents($result['path']) !== $bytes || $transport->calls !== [$ownerUrl]) {
            throw new RuntimeException('The independent reviewer must read the exact receipt after its owner service allows access.');
        }

        $transport->calls = [];
        uploadRejects('confidential_document_denied', 403, fn () => $read($ordinaryReader, $documentId));
        if ($transport->calls !== [$ownerUrl]) throw new RuntimeException('Ordinary read must check the exact linked entity.');

        $transport->calls = [];
        uploadRejects('permission_denied', 403, fn () => $read($finance, $documentId));
        if ($transport->calls !== []) throw new RuntimeException('A reviewer without download permission must be rejected before the owner lookup.');

        $transport->status = 403;
        $transport->calls = [];
        uploadRejects('document_access_denied', 403, fn () => $read($reviewer, $documentId));
        if ($transport->calls !== [$ownerUrl]) throw new RuntimeException('Receipt review permission must respect the exact owner-service denial.');
    }

    $transport->status = 200;
    foreach ([$mixedType, $mixedCase, $invoice] as $documentId) {
        $transport->calls = [];
        uploadRejects('confidential_document_denied', 403, fn () => $read($reviewer, $documentId));
        if ($transport->calls !== [$readCases[$transfer]]) {
            throw new RuntimeException('Mixed links and other confidential documents must be rejected even after the owner allows access.');
        }
    }
} finally {
    if (realpath($fixtureDir) === $fixtureDir) {
        foreach (['receipt.pdf', '.htaccess'] as $file) {
            $path = $fixtureDir.DIRECTORY_SEPARATOR.$file;
            if (realpath($path) === $path) unlink($path);
        }
        rmdir($fixtureDir);
    }
}
echo "[PASS] Independent confidential receipt reads honor download permission, exact owner ACL, and link scope\n";
