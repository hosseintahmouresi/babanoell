<?php
declare(strict_types=1);

use Babanoell\Loans\App\Config;
use Babanoell\Loans\Domain\StatusMachine;
use Babanoell\Loans\Http\DocumentsClient;
use Babanoell\Loans\Http\HttpResponse;
use Babanoell\Loans\Http\HttpTransportInterface;
use Babanoell\Loans\Repository\PdoLoanRepository;
use Babanoell\Loans\Security\Principal;
use Babanoell\Loans\Security\RequestAccessPolicy;
use Babanoell\Loans\Service\CompletedEvidenceService;
use Babanoell\Loans\Service\EvidenceSubmissionException;
use Babanoell\Loans\Service\WorkflowService;
use Babanoell\Loans\Workflow\TaskRepository;
use Babanoell\Loans\Workflow\TaskService;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) require_once $file;
});

function checkEvidence(bool $assertion, string $description): void
{
    if (!$assertion) throw new RuntimeException($description);
}

function expectEvidenceError(string $type, callable $operation, ?string $code = null): void
{
    try { $operation(); }
    catch (Throwable $error) {
        if ($error instanceof $type && ($code === null || $error->publicCode === $code)) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$type);
}

final class EvidenceFixturePdo extends PDO
{
    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace([' FOR UPDATE', 'NOW(6)'], ['', 'CURRENT_TIMESTAMP'], $query), $options);
    }
}

final class EvidenceTransport implements HttpTransportInterface
{
    public ?Closure $onFetch = null;
    public int $calls = 0;

    public function __construct(public string $id, public array $completion) {}

    public function request(string $method, string $url, array $headers = [], ?string $body = null, int $timeoutSeconds = 6): HttpResponse
    {
        $this->calls++;
        checkEvidence($method === 'GET' && str_ends_with($url, '/loan_request/'.$this->id.'/completion')
            && ($headers['Authorization'] ?? null) === 'Bearer participant', 'Documents authority and request identity.');
        if ($this->onFetch !== null) ($this->onFetch)();
        return new HttpResponse(200, ['data'=>$this->completion]);
    }
}

$pdo = new EvidenceFixturePdo('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec(<<<'SQL'
CREATE TABLE loan_requests (
 id TEXT PRIMARY KEY, request_no TEXT, full_name TEXT, status TEXT, row_version INTEGER,
 applicant_user_id TEXT, acceptor_user_id TEXT, plan_id TEXT DEFAULT 'plan', plan_version_id TEXT DEFAULT 'version',
 calculation_run_id TEXT, assigned_bank_user_id TEXT, assigned_operations_user_id TEXT, submitted_at TEXT,
 granted_at TEXT, rejected_at TEXT, cancelled_at TEXT, archived_at TEXT, last_transition_at TEXT,
 plan_rules_snapshot_json TEXT, credit_validation_status TEXT, identity_verification_status TEXT
);
CREATE TABLE installment_plans (id TEXT PRIMARY KEY, name TEXT, code TEXT);
CREATE TABLE installment_plan_versions (id TEXT PRIMARY KEY, type TEXT, version INTEGER, settings_json TEXT, required_documents_json TEXT, rules_json TEXT, eligibility_json TEXT);
CREATE TABLE calculation_runs (id TEXT PRIMARY KEY, result_json TEXT, result_hash TEXT);
CREATE TABLE loan_request_status_history (id TEXT PRIMARY KEY, request_id TEXT, from_status TEXT, to_status TEXT, actor_user_id TEXT, reason TEXT, source TEXT);
CREATE TABLE loan_request_events (id TEXT PRIMARY KEY, request_id TEXT, event_type TEXT, actor_user_id TEXT, result TEXT, details_json TEXT);
CREATE TABLE integration_outbox (id TEXT PRIMARY KEY, event_type TEXT, aggregate_type TEXT, aggregate_id TEXT, destination TEXT, payload_json TEXT, payload_hash TEXT, status TEXT);
CREATE TABLE notifications (id TEXT, recipient_user_id TEXT, notification_type TEXT, channel TEXT, title TEXT, body TEXT, target_url TEXT, status TEXT, metadata_json TEXT);
CREATE TABLE notification_settings (id INTEGER PRIMARY KEY, revision INTEGER, settings_json TEXT);
CREATE TABLE workflow_sla_policies (code TEXT, is_active INTEGER);
CREATE TABLE workflow_tasks (id TEXT PRIMARY KEY, request_id TEXT, task_code TEXT, title TEXT, description TEXT,
 queue_code TEXT, required_permission TEXT, assigned_user_id TEXT, assigned_by_user_id TEXT, status TEXT, priority TEXT,
 active_key TEXT, sla_policy_code TEXT, due_at TEXT, warning_at TEXT, escalation_at TEXT, source TEXT, source_event TEXT,
 created_by_user_id TEXT, completed_at TEXT, cancelled_at TEXT, completion_note TEXT, version_no INTEGER DEFAULT 1,
 UNIQUE (request_id, active_key));
CREATE TABLE workflow_task_history (id TEXT PRIMARY KEY, task_id TEXT, request_id TEXT, action TEXT, from_status TEXT,
 to_status TEXT, actor_user_id TEXT, assigned_user_id TEXT, note TEXT, metadata_json TEXT);
INSERT INTO notification_settings VALUES (1,1,'{}');
INSERT INTO installment_plans VALUES ('plan','Fixture','fixture');
INSERT INTO installment_plan_versions VALUES ('version','market',1,'{}','[]','{}','{}');
SQL);
$id = str_repeat('a', 26);
$applicant = str_repeat('b', 26);
$acceptor = str_repeat('c', 26);
$repo = new PdoLoanRepository($pdo);
$tasks = new TaskService(new TaskRepository($pdo), $repo);
$complete = ['complete'=>true,'required_count'=>1,'approved_count'=>1,'missing'=>[],'pending'=>[],'rejected'=>[],
    'requirements'=>['request_id'=>$id, 'plan_version_id'=>'version']];
$transport = new EvidenceTransport($id, $complete);
$config = new Config('loans','test','localhost',3306,'test','test','','utf8mb4','https://identity.test',documentsBaseUrl:'https://documents.test');
$service = new CompletedEvidenceService(new DocumentsClient($config, $transport), new WorkflowService($repo, new StatusMachine()), $tasks);
$reset = static function () use ($pdo,$id,$applicant,$acceptor,$tasks): void {
    $pdo->exec('DELETE FROM workflow_task_history; DELETE FROM workflow_tasks; DELETE FROM loan_request_status_history; DELETE FROM loan_request_events; DELETE FROM notifications; DELETE FROM integration_outbox; DELETE FROM loan_requests');
    $pdo->prepare("INSERT INTO loan_requests (id,status,row_version,applicant_user_id,acceptor_user_id) VALUES (?, 'docs_completion', 4, ?, ?)")->execute([$id,$applicant,$acceptor]);
    $tasks->syncForRequest($id);
};
$reset();
$loan = static fn () => $repo->getRequest($id);
$permissions = ['loans.requests.read','loans.requests.update','documents.view'];
foreach (['applicant'=>$applicant,'acceptor'=>$acceptor] as $workspace=>$actor) {
    $principal = new Principal($actor,'Fixture',[$workspace],$permissions,[]);
    checkEvidence(CompletedEvidenceService::canSubmit($principal,new RequestAccessPolicy($principal),$loan(),$workspace), 'Explicit ownership in each workspace.');
}
$unrelated = new Principal(str_repeat('d', 26),'Fixture',['acceptor'],$permissions + [],['grants'=>[['scope_type'=>'loan_request','scope_id'=>$id,'effect'=>'allow']]]);
checkEvidence(!CompletedEvidenceService::canSubmit($unrelated,new RequestAccessPolicy($unrelated),$loan(),'acceptor'), 'Visibility alone never makes a participant an owner.');
$transport->completion = array_replace($complete, ['complete'=>false,'approved_count'=>0,'pending'=>['invoice']]);
expectEvidenceError(EvidenceSubmissionException::class, fn () => $service->submit($loan(),$applicant,'participant',4), 'required_documents_incomplete');
$transport->completion = array_replace($complete, ['requirements'=>['request_id'=>'other','plan_version_id'=>'version']]);
expectEvidenceError(EvidenceSubmissionException::class, fn () => $service->submit($loan(),$applicant,'participant',4), 'documents_unavailable');
$transport->completion = $complete;
$pdo->exec("UPDATE loan_requests SET plan_rules_snapshot_json='{".'"requires_bank_validation":true'."}',credit_validation_status='pending'");
$calls = $transport->calls;
expectEvidenceError(InvalidArgumentException::class, fn () => $service->submit($loan(),$applicant,'participant',4));
checkEvidence($transport->calls === $calls, 'Credit guard executes before the remote check.');
$reset();
$transport->onFetch = static fn () => $pdo->exec('UPDATE loan_requests SET row_version=row_version+1');
expectEvidenceError(DomainException::class, fn () => $service->submit($loan(),$applicant,'participant',4));
checkEvidence($loan()['status'] === 'docs_completion', 'Approval based on an old loan snapshot cannot commit.');
$transport->onFetch = null;
$reset();
$pdo->exec("CREATE TRIGGER fail_task BEFORE INSERT ON workflow_tasks WHEN NEW.task_code='grant_registration' BEGIN SELECT RAISE(ABORT, 'injected task failure'); END");
expectEvidenceError(PDOException::class, fn () => $service->submit($loan(),$applicant,'participant',4));
checkEvidence($loan()['status'] === 'docs_completion' && (int) $loan()['row_version'] === 4
    && $pdo->query('SELECT status FROM workflow_tasks')->fetchColumn() === 'open'
    && (int) $pdo->query('SELECT COUNT(*) FROM loan_request_status_history')->fetchColumn() === 0, 'Task failure rolls back the stage, task closure and history.');
$pdo->exec('DROP TRIGGER fail_task');
foreach ([$applicant,$acceptor] as $actor) {
    $reset();
    $updated = $service->submit($loan(),$actor,'participant',4);
    $workflow = $pdo->query('SELECT task_code,status FROM workflow_tasks ORDER BY task_code')->fetchAll(PDO::FETCH_KEY_PAIR);
    checkEvidence($updated['status'] === 'docs_verified' && (int) $updated['row_version'] === 5
        && $workflow === ['document_verification'=>'completed','grant_registration'=>'open'], 'Submit advances one stage and commits both task changes.');
    expectEvidenceError(DomainException::class, fn () => $service->submit($loan(),$actor,'participant',4));
    expectEvidenceError(DomainException::class, fn () => $repo->replaceGuarantors($id, [], $actor, ['draft','need_correction','docs_completion']));
    checkEvidence((int) $pdo->query('SELECT COUNT(*) FROM loan_request_status_history')->fetchColumn() === 1, 'A repeat or delayed guarantor edit does not write an extra transition.');
}
echo "[PASS] Participant ownership, Documents approval, credit guard, stale writes and atomic workflow tasks.\n";
