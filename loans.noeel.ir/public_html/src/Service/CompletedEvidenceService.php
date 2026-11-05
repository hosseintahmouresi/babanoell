<?php
declare(strict_types=1);

namespace Babanoell\Loans\Service;

use Babanoell\Loans\Domain\CreditValidationPolicy;
use Babanoell\Loans\Http\DocumentsClient;
use Babanoell\Loans\Security\Principal;
use Babanoell\Loans\Security\RequestAccessPolicy;
use Babanoell\Loans\Workflow\TaskService;

final class CompletedEvidenceService
{
    public function __construct(
        private readonly DocumentsClient $documents,
        private readonly WorkflowService $workflow,
        private readonly TaskService $tasks,
    ) {}

    public static function canSubmit(Principal $principal, RequestAccessPolicy $access, array $loan, string $workspace): bool
    {
        if ($principal->userId === '' || $principal->isSuperAdmin() || in_array('admin', $principal->roles, true)
            || !$access->canUpdate($loan) || !$principal->can('documents.view')) {
            return false;
        }
        $ownerField = match ($workspace) {
            'applicant'=>'applicant_user_id',
            'acceptor'=>'acceptor_user_id',
            default=>null,
        };
        return $ownerField !== null && in_array($workspace, $principal->roles, true)
            && ($loan[$ownerField] ?? null) === $principal->userId;
    }

    public function submit(array $loan, string $actor, string $bearer, int $expectedVersion): array
    {
        if (($loan['status'] ?? null) !== 'docs_completion' || (int) ($loan['row_version'] ?? 0) !== $expectedVersion) {
            throw new \DomainException('مرحله یا نسخهٔ پرونده تغییر کرده است. صفحه را دوباره بارگذاری کنید.');
        }
        CreditValidationPolicy::assertForTarget($loan, 'docs_verified');

        $id = (string) $loan['id'];
        $completion = $this->documents->completion($id, $bearer);
        if (in_array($completion->status, [401, 403], true)) {
            throw new EvidenceSubmissionException(403, 'document_completion_denied', 'دسترسی به مدارک الزامی این پرونده مجاز نیست.');
        }
        $data = $completion->json['data'] ?? null;
        if (!$completion->ok() || !is_array($data) || !is_bool($data['complete'] ?? null)
            || ($data['requirements']['request_id'] ?? null) !== $id
            || ($data['requirements']['plan_version_id'] ?? null) !== $loan['plan_version_id']) {
            throw new EvidenceSubmissionException(503, 'documents_unavailable', 'وضعیت مدارک این پرونده از سرویس مدارک قابل تأیید نیست. دوباره تلاش کنید.');
        }
        if ($data['complete'] !== true || !is_int($data['required_count'] ?? null) || $data['required_count'] < 0
            || ($data['approved_count'] ?? null) !== $data['required_count']
            || ($data['missing'] ?? null) !== [] || ($data['pending'] ?? null) !== [] || ($data['rejected'] ?? null) !== []) {
            throw new EvidenceSubmissionException(409, 'required_documents_incomplete', 'همهٔ مدارک الزامی پرونده باید تکمیل و بازبینی شوند. وضعیت مدارک را بررسی کنید.');
        }

        return $this->workflow->transition(
            $id,
            $actor,
            'docs_verified',
            'ارسال مدارک تکمیل‌شده توسط طرف پرونده',
            source: 'self_service_evidence',
            expectedVersion: $expectedVersion,
            beforeCommit: fn (array $updated) => $this->tasks->syncForLockedRequest($updated, $actor, 'request.evidence.submitted'),
        );
    }
}
