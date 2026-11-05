<?php
declare(strict_types=1);

namespace Babanoell\Auth\Http\Controllers;

use Babanoell\Auth\Administration\UserDirectory;
use Babanoell\Auth\Http\JsonResponse;
use Babanoell\Auth\Http\Request;
use Babanoell\Auth\Http\ResponseMapper;
use Babanoell\Auth\RateLimit\RateLimitContext;
use Babanoell\Auth\RateLimit\RateLimiterInterface;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

/**
 * Public applicant registration, mirroring WordPress `users_can_register=1`
 * with the `applicant` (mlr_applicant) default role. Self-service accounts can
 * only ever receive the fixed applicant role; role changes remain an admin action.
 */
final class RegistrationController
{
    public function __construct(
        private readonly UserDirectory $users,
        private readonly RateLimiterInterface $limiter,
    ) {}

    public function register(Request $request): JsonResponse
    {
        try {
            $payload = $request->json();
        } catch (InvalidArgumentException) {
            return ResponseMapper::error(422, 'invalid_json', 'بدنهٔ درخواست باید یک شیء JSON باشد.');
        }

        $source = $this->source($request);
        $decision = $this->limiter->check(RateLimitContext::fromRawValues('register', $source, $source, $request->header('X-Request-Id')));
        if (!$decision->allowed()) {
            return ResponseMapper::error(429, 'rate_limited', 'تعداد تلاش‌های ثبت‌نام بیش از حد مجاز است. کمی بعد دوباره تلاش کنید.');
        }

        if (array_diff(array_keys($payload), ['display_name', 'mobile', 'email', 'password']) !== []) {
            return ResponseMapper::error(422, 'validation_failed', 'فیلدهای ارسالی برای ثبت‌نام معتبر نیستند.');
        }
        foreach ($payload as $key => $value) {
            if (!is_string($value)) {
                return ResponseMapper::error(422, 'validation_failed', 'مقدار فیلد '.$key.' معتبر نیست.');
            }
        }

        try {
            $user = $this->users->register($payload);
        } catch (RuntimeException $error) {
            return ResponseMapper::error(422, 'validation_failed', $error->getMessage());
        } catch (Throwable $error) {
            error_log('[identity] registration failed: '.get_class($error));
            return ResponseMapper::error(503, 'registration_unavailable', 'ثبت‌نام موقتاً در دسترس نیست.');
        }

        return new JsonResponse(201, ['data' => ['user' => [
            'id' => (string) ($user['id'] ?? ''),
            'display_name' => (string) ($user['display_name'] ?? ''),
            'status' => (string) ($user['status'] ?? 'active'),
        ]]]);
    }

    /** Only the direct client address is used, never a caller-supplied body value. */
    private function source(Request $request): string
    {
        $forwarded = (string) ($request->header('X-Forwarded-For') ?? '');
        $candidate = trim(explode(',', $forwarded)[0]);
        if ($candidate !== '' && filter_var($candidate, FILTER_VALIDATE_IP) !== false) return $candidate;
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
        return filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : 'unknown';
    }
}
