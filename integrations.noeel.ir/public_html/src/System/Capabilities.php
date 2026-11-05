<?php
declare(strict_types=1);
namespace Babanoell\Integrations\System;

use Babanoell\Integrations\Support\Config;
use Babanoell\Integrations\Support\ProviderException;

/**
 * Provider capabilities that can be switched off without touching the env file.
 *
 * The registry is deliberately a file, not a database table: it must stay
 * readable and editable even when a provider (or its database) is broken.
 * Every capability defaults to enabled, so a missing file never changes the
 * behaviour of a working installation.
 */
final class Capabilities
{
    /** @var array<string,array{label:string,kind:string,summary:string,requires:array<int,string>,route_prefix:string}> */
    public const CATALOG = [
        'sms' => [
            'label' => 'پیامک خدماتی',
            'kind' => 'channel',
            'summary' => 'کد تأیید قرارداد، کد ورود پنل و پیامک وضعیت پرونده‌ها از پنل ملی‌پیامک.',
            'requires' => ['INTEGRATIONS_SMS_USERNAME', 'INTEGRATIONS_SMS_PASSWORD'],
            'route_prefix' => '/api/v1/sms/',
        ],
        'shahkar' => [
            'label' => 'استعلام هویت (شاهکار)',
            'kind' => 'provider',
            'summary' => 'تطبیق کد ملی و شمارهٔ همراه پیش از ادامهٔ پرونده.',
            'requires' => ['INTEGRATIONS_SHAHKAR_CLIENT_ID', 'INTEGRATIONS_SHAHKAR_CLIENT_SECRET', 'INTEGRATIONS_SHAHKAR_OWNER_NID'],
            'route_prefix' => '/api/v1/shahkar/',
        ],
        'credit' => [
            'label' => 'استعلام اعتبار (ICS24)',
            'kind' => 'provider',
            'summary' => 'دریافت گزارش اعتبارسنجی متقاضی و نتیجهٔ بررسی.',
            'requires' => ['INTEGRATIONS_ICS24_URL', 'INTEGRATIONS_ICS24_USERNAME', 'INTEGRATIONS_ICS24_PASSWORD'],
            'route_prefix' => '/api/v1/credit/',
        ],
        'zarinpal' => [
            'label' => 'پرداخت اینترنتی (زرین‌پال)',
            'kind' => 'gateway',
            'summary' => 'پرداخت مبلغ دلخواه از صفحهٔ عمومی پرداخت؛ همان درگاهی که در وردپرس استفاده می‌شد.',
            'requires' => ['INTEGRATIONS_ZARINPAL_MERCHANT_ID'],
            'route_prefix' => '/api/v1/zarinpal/',
        ],
        'greenpay' => [
            'label' => 'پرداخت و انتقال (GreenPay)',
            'kind' => 'provider',
            'summary' => 'کسری، کد پیامکی و انتقال مالی از کیف پول گرین‌پی.',
            'requires' => ['INTEGRATIONS_GREENPAY_AUTH_URL', 'INTEGRATIONS_GREENPAY_PURCHASE_URL', 'INTEGRATIONS_GREENPAY_USERNAME', 'INTEGRATIONS_GREENPAY_PASSWORD', 'INTEGRATIONS_GREENPAY_TERMINAL'],
            'route_prefix' => '/api/v1/greenpay/',
        ],
    ];

    private readonly string $dir;

    public function __construct(?string $root = null)
    {
        $this->dir = rtrim($root ?? dirname(__DIR__, 2), '/') . '/storage/capabilities';
    }

    /** @return array<string,bool> */
    public function states(): array
    {
        $path = $this->dir . '/state.json';
        $states = [];
        foreach (array_keys(self::CATALOG) as $id) {
            $states[$id] = true;
        }
        if (!is_file($path)) {
            return $states;
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        if (!is_array($decoded) || !is_array($decoded['disabled'] ?? null)) {
            return $states;
        }
        foreach ($decoded['disabled'] as $id) {
            if (is_string($id) && isset($states[$id])) {
                $states[$id] = false;
            }
        }
        return $states;
    }

    public function revision(): int
    {
        $path = $this->dir . '/state.json';
        if (!is_file($path)) {
            return 0;
        }
        $decoded = json_decode((string) @file_get_contents($path), true);
        return is_array($decoded) ? max(0, (int) ($decoded['revision'] ?? 0)) : 0;
    }

    public function enabled(string $id): bool
    {
        $states = $this->states();
        return $states[$id] ?? true;
    }

    public function assertEnabled(string $id): void
    {
        if (!$this->enabled($id)) {
            throw new ProviderException('capability_disabled', 503);
        }
    }

    /** The capability that owns a request path, if any. */
    public static function forPath(string $path): ?string
    {
        foreach (self::CATALOG as $id => $capability) {
            if (str_starts_with($path, $capability['route_prefix'])) {
                return $id;
            }
        }
        return null;
    }

    /** @return array<string,array<string,mixed>> */
    public function descriptor(): array
    {
        $states = $this->states();
        $output = [];
        foreach (self::CATALOG as $id => $capability) {
            $missing = [];
            foreach ($capability['requires'] as $key) {
                if (trim(Config::get($key)) === '') {
                    $missing[] = $key;
                }
            }
            $output[$id] = [
                'id' => $id,
                'label' => $capability['label'],
                'kind' => $capability['kind'],
                'summary' => $capability['summary'],
                'enabled' => $states[$id],
                'configured' => $missing === [],
                'missing' => $missing,
                'required' => count($capability['requires']),
            ];
        }
        return $output;
    }

    /**
     * @param array<int,mixed> $updates list of ['id'=>string,'enabled'=>bool]
     * @return array{revision:int,capabilities:array<string,array<string,mixed>>}
     */
    public function save(array $updates, int $expectedRevision, string $actor): array
    {
        if (array_values($updates) !== $updates || $updates === []) {
            throw new \InvalidArgumentException('invalid_capability_payload');
        }
        $states = $this->states();
        foreach ($updates as $update) {
            if (!is_array($update) || !isset($update['id']) || !is_string($update['id']) || !array_key_exists('enabled', $update)) {
                throw new \InvalidArgumentException('invalid_capability_payload');
            }
            if (!isset(self::CATALOG[$update['id']])) {
                throw new \InvalidArgumentException('unknown_capability');
            }
            $states[$update['id']] = (bool) $update['enabled'];
        }
        if (!preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $actor)) {
            throw new \InvalidArgumentException('invalid_actor');
        }
        if (!is_dir($this->dir) && !@mkdir($this->dir, 0700, true) && !is_dir($this->dir)) {
            throw new \RuntimeException('capability_directory_unwritable');
        }
        @chmod($this->dir, 0700);
        $lock = @fopen($this->dir . '/state.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException('capability_lock_unavailable');
        }
        try {
            if (!flock($lock, LOCK_EX)) {
                throw new \RuntimeException('capability_lock_failed');
            }
            if ($this->revision() !== $expectedRevision) {
                throw new ProviderException('capability_revision_conflict', 409);
            }
            $disabled = [];
            foreach ($states as $id => $enabled) {
                if (!$enabled) {
                    $disabled[] = $id;
                }
            }
            $next = ['revision' => $expectedRevision + 1, 'disabled' => $disabled, 'updated_at' => gmdate('c'), 'updated_by' => $actor];
            $encoded = json_encode($next, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
            $temp = @tempnam($this->dir, '.state-');
            if ($temp === false) {
                throw new \RuntimeException('capability_staging_unavailable');
            }
            try {
                if (file_put_contents($temp, $encoded, LOCK_EX) !== strlen($encoded)) {
                    throw new \RuntimeException('capability_write_failed');
                }
                @chmod($temp, 0600);
                $audit = json_encode(['at' => gmdate('c'), 'actor' => $actor, 'disabled' => $disabled], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
                $handle = @fopen($this->dir . '/audit.jsonl', 'ab');
                if ($handle === false) {
                    throw new \RuntimeException('capability_audit_unavailable');
                }
                try {
                    if (fwrite($handle, $audit) !== strlen($audit) || !fflush($handle)) {
                        throw new \RuntimeException('capability_audit_failed');
                    }
                } finally {
                    fclose($handle);
                }
                @chmod($this->dir . '/audit.jsonl', 0600);
                if (!@rename($temp, $this->dir . '/state.json')) {
                    throw new \RuntimeException('capability_replace_failed');
                }
            } finally {
                if (is_file($temp)) {
                    @unlink($temp);
                }
            }
            return ['revision' => $next['revision'], 'capabilities' => $this->descriptor()];
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
