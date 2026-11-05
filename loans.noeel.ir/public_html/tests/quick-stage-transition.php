<?php
declare(strict_types=1);

use Babanoell\Loans\Domain\StatusMachine;
use Babanoell\Loans\Repository\PdoLoanRepository;
use Babanoell\Loans\Security\Principal;
use Babanoell\Loans\Security\RequestAccessPolicy;
use Babanoell\Loans\Service\WorkflowService;

if (PHP_SAPI !== 'cli') exit(1);
$root = dirname(__DIR__);
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Babanoell\\Loans\\';
    if (!str_starts_with($class, $prefix)) return;
    $file = $root.'/src/'.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
    if (is_file($file)) require_once $file;
});

function verifyTransition(bool $actual, string $message): void
{
    if (!$actual) throw new RuntimeException($message);
}

function expectTransitionError(string $type, callable $action): void
{
    try {
        $action();
    } catch (Throwable $error) {
        if ($error instanceof $type) return;
        throw $error;
    }
    throw new RuntimeException('Expected '.$type);
}

final class QuickTransitionFixturePdo extends PDO
{
    public ?Closure $beforeNextTransaction = null;

    public function beginTransaction(): bool
    {
        $hook = $this->beforeNextTransaction;
        $this->beforeNextTransaction = null;
        if ($hook !== null) $hook();
        return parent::beginTransaction();
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare(str_replace([' FOR UPDATE', 'NOW(6)'], ['', 'CURRENT_TIMESTAMP'], $query), $options);
    }
}

$pdo = new QuickTransitionFixturePdo('sqlite::memory:', options: [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$pdo->exec(<<<'SQL'
CREATE TABLE loan_requests (
    id TEXT PRIMARY KEY, status TEXT NOT NULL, row_version INTEGER NOT NULL, created_by_user_id TEXT,
    plan_id TEXT DEFAULT 'plan', plan_version_id TEXT DEFAULT 'version', calculation_run_id TEXT,
    assigned_bank_user_id TEXT, submitted_at TEXT, granted_at TEXT, rejected_at TEXT, cancelled_at TEXT,
    archived_at TEXT, last_transition_at TEXT, plan_rules_snapshot_json TEXT,
    credit_validation_status TEXT, identity_verification_status TEXT
);
CREATE TABLE installment_plans (id TEXT PRIMARY KEY, name TEXT, code TEXT);
CREATE TABLE installment_plan_versions (id TEXT PRIMARY KEY, type TEXT, version INTEGER, settings_json TEXT,
    required_documents_json TEXT, rules_json TEXT, eligibility_json TEXT);
CREATE TABLE calculation_runs (id TEXT PRIMARY KEY, result_json TEXT, result_hash TEXT);
CREATE TABLE loan_request_status_history (id TEXT PRIMARY KEY, request_id TEXT, from_status TEXT, to_status TEXT, actor_user_id TEXT, reason TEXT, source TEXT);
CREATE TABLE loan_request_events (id TEXT PRIMARY KEY, request_id TEXT, event_type TEXT, actor_user_id TEXT, result TEXT, details_json TEXT);
CREATE TABLE integration_outbox (id TEXT PRIMARY KEY, event_type TEXT, aggregate_type TEXT, aggregate_id TEXT, destination TEXT, payload_json TEXT, payload_hash TEXT, status TEXT);
CREATE TABLE notification_settings (id INTEGER PRIMARY KEY, revision INTEGER, settings_json TEXT);
INSERT INTO notification_settings VALUES (1,1,'{}');
INSERT INTO installment_plans VALUES ('plan','Fixture','fixture');
INSERT INTO installment_plan_versions VALUES ('version','market',1,'{}','[]','{}','{}');
SQL);
$id = str_repeat('a', 26);
$actor = str_repeat('b', 26);
$bank = str_repeat('c', 26);
$pdo->prepare("INSERT INTO loan_requests (id,status,row_version,created_by_user_id) VALUES (?, 'under_review', 4, ?)")->execute([$id, $actor]);
$repo = new PdoLoanRepository($pdo);
$workflow = new WorkflowService($repo, new StatusMachine());
$counts = static fn (): array => array_map(static fn (string $table): int => (int) $pdo->query('SELECT COUNT(*) FROM '.$table)->fetchColumn(), [
    'loan_request_status_history', 'loan_request_events', 'integration_outbox',
]);
$load = static fn (): array => $repo->getRequest($id);
$codes = static fn (array $case, bool $canAssign): array => array_column($workflow->allowed($case, $canAssign), 'code');

$case = $load();
verifyTransition($codes($case, false) === ['need_correction','rejected'], 'Bank approval is hidden if assignment is missing and the actor cannot supply it.');
verifyTransition(in_array('expert_approved', $codes($case, true), true), 'An authorized assigner can see bank approval.');
$assigned = array_replace($case, ['assigned_bank_user_id'=>$bank]);
verifyTransition(in_array('expert_approved', $codes($assigned, false), true), 'A saved bank assignment satisfies the bank approval requirement.');
$guarded = array_replace($assigned, ['plan_rules'=>['requires_bank_validation'=>true], 'credit_validation_status'=>'pending']);
verifyTransition(!in_array('expert_approved', $codes($guarded, true), true), 'Pending credit hides protected options even for an assigner.');
$staff = new Principal($actor, 'Fixture', ['operations_expert'], ['loans.requests.read','loans.requests.transition']);
$reader = new Principal($actor, 'Fixture', ['operations_expert'], ['loans.requests.read']);
$foreignLoan = array_replace($case, ['created_by_user_id'=>$bank]);
verifyTransition((new RequestAccessPolicy($staff))->canTransition($case)
    && !(new RequestAccessPolicy($staff))->canTransition($foreignLoan)
    && !(new RequestAccessPolicy($reader))->canTransition($case), 'Stage options require permission and case scope.');

expectTransitionError(DomainException::class, fn () => $workflow->transition($id, $actor, 'rejected', 'fixture reason', expectedVersion: 3));
verifyTransition($counts() === [0,0,0] && $load() === $case, 'A stale case fails before writing.');
$pdo->beforeNextTransaction = static function () use ($pdo, $id): void {
    $pdo->prepare('UPDATE loan_requests SET row_version=row_version+1 WHERE id=?')->execute([$id]);
};
expectTransitionError(DomainException::class, fn () => $workflow->transition($id, $actor, 'rejected', 'fixture reason', expectedVersion: 4));
verifyTransition($counts() === [0,0,0] && $load()['status'] === 'under_review' && (int) $load()['row_version'] === 5,
    'A same-stage concurrent update is preserved and emits no transition records.');

expectTransitionError(InvalidArgumentException::class, fn () => $workflow->transition($id, $actor, 'rejected', expectedVersion: 5));
verifyTransition($counts() === [0,1,0], 'Missing reason still emits a denial audit entry.');
$updated = $workflow->transition($id, $actor, 'rejected', 'fixture reason', expectedVersion: 5);
verifyTransition($updated['status'] === 'rejected' && (int) $updated['row_version'] === 6 && $counts() === [1,2,1],
    'A matching version commits exactly one transition and its side effects.');
$legacy = $workflow->transition($id, $actor, 'under_review');
verifyTransition($legacy['status'] === 'under_review' && (int) $legacy['row_version'] === 7 && $counts() === [2,3,2],
    'An existing caller can still omit the expected version.');

$pdo->prepare("UPDATE loan_requests SET status='draft' WHERE id=?")->execute([$id]);
expectTransitionError(DomainException::class, fn () => $repo->applyTransition($id, 'draft', 'submitted', $actor, '', expectedVersion: 6));
verifyTransition($load()['status'] === 'draft' && $counts() === [2,3,2], 'The submission lock rejects stale versions before input or evidence processing.');

$router = (string) file_get_contents($root.'/public/index.php');
foreach (["(\$q['include_transitions'] ?? null) === '1' && !\$isSelfService", '$recordPolicy->canTransition($loan)',
    "['allowed_transitions'] = \$visibleTransitions(\$transitionCase)", '$workflow->allowed($loan, $canAssignBank)',
    "JsonResponse::error(422, 'invalid_expected_version'", "JsonResponse::error(409, 'transition_version_conflict'"] as $wire) {
    verifyTransition(str_contains($router, $wire), 'Missing transition route wiring '.$wire);
}
echo "[PASS] Authorized stage options, credit and assignment guards, atomic stale version detection, legacy callers and audit history.\n";
