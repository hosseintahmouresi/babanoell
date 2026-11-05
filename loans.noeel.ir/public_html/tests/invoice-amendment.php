<?php
declare(strict_types=1);

use Babanoell\Loans\Domain\InvoiceAmendment;
use Babanoell\Loans\Repository\PdoLoanRepository;
use Babanoell\Loans\Security\AccessDeniedException;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $path = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($path)) require $path;
});
function verifyInvoice(bool $value, string $message): void
{
    if (!$value) throw new RuntimeException($message);
}
function rejectInvoice(string $class, callable $action): void
{
    try { $action(); }
    catch (Throwable $failure) {
        if (!$failure instanceof $class) throw $failure;
        return;
    }
    throw new RuntimeException('Expected '.$class);
}

$id = str_repeat('a', 26);
$actor = str_repeat('b', 26);
$other = str_repeat('c', 26);
$input = [
    ['code'=>'X-1','description'=>'خدمت نمونه','order_qty'=>'۳','sent_qty'=>'۲','returned_qty'=>'۱','unit'=>'بسته','unit_price'=>'۱٬۰۰۰٫۲۵','total_price'=>'1.00'],
    ['description'=>'تحویل آزمایشی','qty'=>'2','unit_price'=>'50.10'],
    ['description'=>'قلم رایگان','quantity'=>'1','unit_price'=>'0'],
];
$invoice = InvoiceAmendment::normalize($input);
verifyInvoice($invoice['total'] === '3100.95' && $invoice['items'][0]['total_price'] === '3000.75', 'Ordered quantity must determine exact amounts.');
verifyInvoice($invoice['items'][0]['sent_qty'] === 2 && $invoice['items'][0]['returned_qty'] === 1 && $invoice['items'][0]['unit'] === 'بسته', 'Tracking data lost.');
verifyInvoice($invoice['items'][1]['sent_qty'] === 0 && $invoice['items'][2]['total_price'] === '0.00', 'Optional quantities and free items are valid.');
$upper = InvoiceAmendment::normalize([['quantity'=>1,'unit_price'=>'999999999999999999.99']]);
verifyInvoice($upper['total'] === '999999999999999999.99', 'DECIMAL(20,2) boundary lost.');
rejectInvoice(InvalidArgumentException::class, fn () => InvoiceAmendment::normalize([['quantity'=>2,'unit_price'=>'999999999999999999.99']]));
rejectInvoice(InvalidArgumentException::class, fn () => InvoiceAmendment::normalize([['quantity'=>1,'unit_price'=>'10.123']]));
rejectInvoice(InvalidArgumentException::class, fn () => InvoiceAmendment::normalize([['quantity'=>0,'unit_price'=>'10']]));
rejectInvoice(InvalidArgumentException::class, fn () => InvoiceAmendment::normalize([]));
rejectInvoice(InvalidArgumentException::class, fn () => InvoiceAmendment::expectedVersion('1e3'));
verifyInvoice(InvoiceAmendment::expectedVersion('10') === 10, 'Version should parse as an integer.');

$case = ['id'=>$id,'assigned_bank_user_id'=>$actor];
verifyInvoice(InvoiceAmendment::allowedActor($case, $other, true, false), 'An authorized admin must be able to edit.');
verifyInvoice(InvoiceAmendment::allowedActor($case, $actor, false, true), 'Assigned bank expert should be eligible.');
verifyInvoice(!InvoiceAmendment::allowedActor($case, $other, false, true) && !InvoiceAmendment::allowedActor($case, $actor, false, false), 'A different bank expert or other actor must not edit.');
$contract = ['subject_type'=>'loan_request','subject_id'=>$id,'status'=>'pending'];
verifyInvoice(!InvoiceAmendment::signedContract($id, [$contract]), 'An unsigned contract should remain eligible.');
verifyInvoice(InvoiceAmendment::signedContract($id, [$contract, array_replace($contract, ['status'=>'signed'])]), 'An older signed revision must freeze editing.');
verifyInvoice(InvoiceAmendment::signedContract($id, [array_replace($contract, ['status'=>'legacy_imported'])]), 'Imported signed contract should freeze editing.');
verifyInvoice(InvoiceAmendment::signedContract($id, [$contract + ['signed_at'=>'2026-01-01']]), 'Signature timestamp must freeze editing.');
rejectInvoice(UnexpectedValueException::class, fn () => InvoiceAmendment::signedContract($id, [array_replace($contract, ['subject_id'=>$other])]));
rejectInvoice(UnexpectedValueException::class, fn () => InvoiceAmendment::signedContract($id, null));

if (!in_array('sqlite', PDO::getAvailableDrivers(), true)) throw new RuntimeException('Enable pdo_sqlite for the invoice transaction fixture.');
final class InvoiceFixturePdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        if (str_ends_with($query, ' FOR UPDATE')) verifyInvoice($this->inTransaction(), 'Lock must be held inside the invoice transaction.');
        return parent::prepare(str_replace(' FOR UPDATE', '', $query), $options);
    }
}
$pdo = new InvoiceFixturePdo('sqlite::memory:', options:[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec(<<<'SQL'
CREATE TABLE loan_requests(id TEXT PRIMARY KEY, assigned_bank_user_id TEXT, row_version INTEGER, status TEXT, granted_at TEXT,
    order_items_json TEXT, order_total TEXT, requested_amount TEXT, facility_amount TEXT, installment_amount TEXT);
CREATE TABLE loan_request_events(id TEXT PRIMARY KEY,request_id TEXT,event_type TEXT,actor_user_id TEXT,result TEXT,details_json TEXT);
SQL);
$pdo->prepare('INSERT INTO loan_requests VALUES(?,?,?,?,?,?,?,?,?,?)')->execute([$id,$actor,1,'under_review',null,'[{"description":"ثبت اولیه"}]','2000.00','2000.00','1800.25','15.40']);
$repo = new PdoLoanRepository($pdo);
$allowed = fn (array $row): bool => InvoiceAmendment::allowedActor($row, $actor, false, true);
$locked = fn (): array => $pdo->query('SELECT * FROM loan_requests')->fetch();
$history = fn (): array => $pdo->query('SELECT details_json FROM loan_request_events ORDER BY rowid')->fetchAll(PDO::FETCH_COLUMN);
$original = $locked();
verifyInvoice($repo->invoiceAmendment($id) === null, 'Base case should not have an amendment.');
$result = $repo->saveInvoiceAmendment($id, $actor, 1, $invoice, $allowed);
verifyInvoice($result === ['invoice'=>$invoice,'row_version'=>2] && $locked() === array_replace($original, ['row_version'=>2]), 'Canonical financial values and order must stay frozen.');
$event = json_decode($history()[0], true, flags:JSON_THROW_ON_ERROR);
verifyInvoice($event['before'] === ['items'=>[['description'=>'ثبت اولیه']],'total'=>'2000.00'] && $event['after'] === $invoice, 'Audit record must contain original and amended invoice.');
verifyInvoice($repo->saveInvoiceAmendment($id, $actor, 2, $invoice, $allowed)['row_version'] === 2 && count($history()) === 1, 'No-op must avoid creating a new revision.');
rejectInvoice(DomainException::class, fn () => $repo->saveInvoiceAmendment($id, $actor, 1, $invoice, $allowed));
$second = InvoiceAmendment::normalize([['code'=>'new','quantity'=>2,'unit_price'=>'10.00']]);
$repo->saveInvoiceAmendment($id, $actor, 2, $second, $allowed);
verifyInvoice($repo->invoiceAmendment($id) === $second && json_decode($history()[1], true)['before'] === $invoice, 'Printed revision must follow save order.');
$pdo->exec('CREATE TRIGGER fail_amendment BEFORE INSERT ON loan_request_events BEGIN SELECT RAISE(ABORT, "fixture audit failure"); END');
rejectInvoice(PDOException::class, fn () => $repo->saveInvoiceAmendment($id, $actor, 3, $invoice, $allowed));
verifyInvoice($locked()['row_version'] === 3 && $repo->invoiceAmendment($id) === $second && count($history()) === 2, 'Audit failure must roll back invoice write and row version.');
$pdo->prepare('UPDATE loan_requests SET assigned_bank_user_id=?')->execute([$other]);
rejectInvoice(AccessDeniedException::class, fn () => $repo->saveInvoiceAmendment($id, $actor, 3, $invoice, $allowed));
$pdo->exec("UPDATE loan_requests SET status='granted', granted_at='2026-01-01'");
rejectInvoice(DomainException::class, fn () => $repo->saveInvoiceAmendment($id, $actor, 3, $invoice, static fn (): bool => true));
verifyInvoice(count($history()) === 2 && $repo->invoiceAmendment($id) === $second, 'Rejected writes must leave the revision intact.');
echo "[PASS] Exact invoice totals, same-case authorization, signed-contract guard and atomic amendment history.\n";
