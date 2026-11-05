<?php

declare(strict_types=1);

namespace Babanoell\Finance\Service;

final class MerchantCycleException extends \RuntimeException
{
    public function __construct(
        public readonly int $httpStatus,
        public readonly string $publicCode,
        string $message,
    ) {
        parent::__construct($message);
    }
}
