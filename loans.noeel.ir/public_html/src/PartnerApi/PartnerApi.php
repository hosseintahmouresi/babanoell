<?php
declare(strict_types=1);

namespace Babanoell\Loans\PartnerApi;

use Babanoell\Loans\Http\JsonResponse;
use Babanoell\Loans\Http\Request;
use Babanoell\Loans\Service\PublicCalculator;
use InvalidArgumentException;
use Throwable;

/**
 * Public partner API for the instalment calculator.
 *
 *   GET  /api/v1/open/v1/meta    service, limits and links
 *   GET  /api/v1/open/v1/plans   plans exposed to the calculator
 *   POST /api/v1/open/v1/quote   instalment quote for a plan
 *
 * Quotes are computed by the same engine the panel uses and are never stored.
 * The whole surface is switched off unless config/partner-api.local.php exists
 * with enabled => true (PARTNER_API_ENABLED overrides it).
 */
final class PartnerApi
{
    public const PREFIX = '/api/v1/open/v1';
    public const MAX_BODY_BYTES = 4096;

    private readonly PartnerApiConfig $config;
    private readonly PartnerApiGuard $guard;

    public function __construct(string $root, private readonly string $serviceVersion)
    {
        $this->config = PartnerApiConfig::forRoot($root, self::enabledOverride());
        $this->guard = new PartnerApiGuard($this->config, rtrim($root, '/\\') . '/storage/partner-api');
    }

    public function handle(Request $request, PublicCalculator $calculator): never
    {
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, max-age=0');
        header('Referrer-Policy: no-referrer');
        foreach ($this->guard->corsHeaders($request->header('origin'), $this->config->allOrigins()) as $name => $value) {
            header($name . ': ' . $value);
        }
        $method = $request->method();
        if ($method === 'OPTIONS') {
            header('Allow: GET, POST, OPTIONS');
            http_response_code(204);
            exit;
        }
        if (!$this->config->enabled()) {
            JsonResponse::error(503, 'partner_api_disabled', 'دسترسی API محاسبه‌گر برای سامانه‌های بیرونی فعلاً فعال نیست.');
        }
        $auth = $this->guard->authenticate($request->header('x-api-key'));
        if ($auth['ok'] !== true || !is_array($auth['client'])) {
            $this->fail((string) $auth['error']);
        }
        $client = $auth['client'];
        if (!$this->guard->originAllowed($request->header('origin'), $client)) {
            JsonResponse::error(403, 'origin_not_allowed', 'دامنهٔ فراخوان برای این کلید API مجاز نیست.');
        }
        $throttle = $this->guard->throttle($client);
        header('X-RateLimit-Limit: ' . $throttle['limit']);
        header('X-RateLimit-Remaining: ' . $throttle['remaining']);
        header('X-RateLimit-Reset: ' . $throttle['reset']);
        if (!$throttle['allowed']) {
            header('Retry-After: ' . $throttle['reset']);
            JsonResponse::error(429, 'rate_limit_exceeded', 'تعداد درخواست‌ها از سقف مجاز این کلید بیش‌تر شده است.');
        }

        $path = $request->path();
        if ($path === self::PREFIX . '/meta') {
            if ($method !== 'GET') $this->methodNotAllowed();
            JsonResponse::ok([
                'service' => 'loans',
                'api_version' => 'v1',
                'service_version' => $this->serviceVersion,
                'plan_types' => ['market', 'leasing'],
                'endpoints' => ['plans' => self::PREFIX . '/plans', 'quote' => self::PREFIX . '/quote', 'meta' => self::PREFIX . '/meta'],
                'limits' => [
                    'max_body_bytes' => self::MAX_BODY_BYTES,
                    'plans_page_size' => 100,
                    'rate_limit_per_minute' => (int) $client['rate_limit_per_minute'],
                ],
                'server_time' => gmdate('c'),
            ]);
        }

        if ($path === self::PREFIX . '/plans') {
            if ($method !== 'GET') $this->methodNotAllowed();
            $page = filter_var($request->query()['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
            if ($page === false) JsonResponse::error(422, 'validation_failed', 'شمارهٔ صفحه معتبر نیست.');
            JsonResponse::ok($calculator->catalog((int) $page));
        }

        if ($path === self::PREFIX . '/quote') {
            if ($method !== 'POST') $this->methodNotAllowed();
            $type = strtolower((string) ($request->header('content-type') ?? ''));
            if (!str_contains($type, 'application/json')) {
                JsonResponse::error(415, 'unsupported_media_type', 'بدنهٔ درخواست باید JSON با Content-Type: application/json باشد.');
            }
            if (strlen($request->rawBody()) > self::MAX_BODY_BYTES) {
                JsonResponse::error(413, 'request_too_large', 'حجم بدنهٔ درخواست بیش از حد مجاز است.');
            }
            try {
                JsonResponse::ok($calculator->quote($request->json()));
            } catch (InvalidArgumentException $error) {
                JsonResponse::error(422, 'validation_failed', $error->getMessage());
            } catch (Throwable) {
                JsonResponse::error(500, 'internal_error', 'محاسبه در حال حاضر ممکن نیست. بعداً دوباره تلاش کنید.');
            }
        }

        JsonResponse::error(404, 'route_not_found', 'مسیر درخواستی در API محاسبه‌گر وجود ندارد.');
    }

    private function methodNotAllowed(): never
    {
        header('Allow: GET, POST');
        JsonResponse::error(405, 'method_not_allowed', 'روش درخواست پشتیبانی نمی‌شود.');
    }

    private function fail(string $error): never
    {
        match ($error) {
            'api_key_required' => JsonResponse::error(401, 'api_key_required', 'کلید API در سرآیند X-Api-Key ارسال نشده است.'),
            'api_key_invalid' => JsonResponse::error(401, 'api_key_invalid', 'کلید API معتبر نیست یا باطل شده است.'),
            default => JsonResponse::error(503, 'partner_api_disabled', 'دسترسی API محاسبه‌گر برای سامانه‌های بیرونی فعلاً فعال نیست.'),
        };
    }

    private static function enabledOverride(): ?string
    {
        if (function_exists('babanoell_loans_env')) {
            $value = babanoell_loans_env('PARTNER_API_ENABLED');
            return is_string($value) ? $value : null;
        }
        $value = getenv('PARTNER_API_ENABLED');
        return is_string($value) && $value !== '' ? $value : null;
    }
}
