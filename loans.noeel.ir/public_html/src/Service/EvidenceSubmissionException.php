<?php
declare(strict_types=1);

namespace Babanoell\Loans\Service;

final class EvidenceSubmissionException extends \RuntimeException
{
    public function __construct(public readonly int $httpStatus, public readonly string $publicCode, string $message)
    {
        parent::__construct($message);
    }
}
