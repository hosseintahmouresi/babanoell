<?php
declare(strict_types=1);

namespace Babanoell\Loans\Security;

use Babanoell\Loans\Http\IdentityClient;
use InvalidArgumentException;

final class AssignmentExpertValidator
{
    public const BANK = 'bank_expert';
    public const OPERATIONS = 'operations_expert';

    public function __construct(private readonly IdentityClient $identity)
    {
    }

    /** An empty value represents unassignment only for callers which already support it. */
    public function validate(string $role, mixed $target, string $bearer, bool $allowUnassigned = false): string
    {
        if (!in_array($role, [self::BANK, self::OPERATIONS], true)) {
            throw new InvalidArgumentException('نوع ارجاع معتبر نیست.');
        }
        $id = is_string($target) ? trim($target, " \t\r\n") : null;
        if ($allowUnassigned && ($target === null || $id === '')) {
            return '';
        }
        if ($id === null || !preg_match('/^[a-f0-9]{26}$/D', $id)) {
            throw new InvalidArgumentException('شناسه کاربر مقصد معتبر نیست.');
        }
        if ($bearer === '') {
            throw new AssignmentDirectoryUnavailable();
        }

        try {
            $response = $this->identity->assignmentExpert($role, $id, $bearer);
        } catch (\Throwable $error) {
            throw new AssignmentDirectoryUnavailable($error);
        }
        if ($response->status !== 200 || $response->networkError !== null) {
            throw new AssignmentDirectoryUnavailable();
        }

        $data = $response->json['data'] ?? null;
        $items = is_array($data) ? ($data['items'] ?? null) : null;
        if (!is_array($items) || !array_is_list($items) || count($items) > 1
            || ($data['total'] ?? null) !== count($items) || ($data['page'] ?? null) !== 1
            || !is_int($data['per_page'] ?? null) || $data['per_page'] < 1) {
            throw new AssignmentDirectoryUnavailable();
        }
        if ($items === []) {
            throw new InvalidArgumentException('کاربر مقصد فعال نیست یا نقش لازم برای ارجاع را ندارد.');
        }
        $expert = $items[0];
        if (!is_array($expert) || ($expert['id'] ?? null) !== $id || !is_string($expert['display_name'] ?? null)) {
            throw new AssignmentDirectoryUnavailable();
        }
        return $id;
    }
}
