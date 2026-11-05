<?php
declare(strict_types=1);

namespace Babanoell\Loans\Security;

use RuntimeException;

final class AssignmentDirectoryUnavailable extends RuntimeException
{
    public function __construct(?\Throwable $previous = null)
    {
        parent::__construct('تأیید کارشناس از سرویس هویت ممکن نیست. کمی بعد دوباره تلاش کنید.', 0, $previous);
    }
}
