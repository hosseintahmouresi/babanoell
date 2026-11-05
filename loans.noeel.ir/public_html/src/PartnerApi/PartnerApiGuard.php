<?php
declare(strict_types=1);

namespace Babanoell\Loans\PartnerApi;

/**
 * Authentication, CORS and throttling for the partner calculator API.
 *
 * Every method returns plain arrays so the whole guard is testable without a
 * web server or a database.
 */
final class PartnerApiGuard
{
    public function __construct(private readonly PartnerApiConfig $config, private readonly string $storageDir) {}

    /**
     * CORS headers for a request from $origin, or [] when the origin is not on
     * any client's allow-list.
     *
     * @param array<int,string> $allowedOrigins
     * @return array<string,string>
     */
    public function corsHeaders(?string $origin, array $allowedOrigins): array
    {
        $origin = PartnerApiConfig::origin($origin);
        if ($origin === null || !in_array($origin, $allowedOrigins, true)) return [];
        return [
            'Access-Control-Allow-Origin' => $origin,
            'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
            'Access-Control-Allow-Headers' => 'Content-Type, X-Api-Key, X-Request-Id',
            'Access-Control-Max-Age' => '600',
            'Access-Control-Expose-Headers' => 'X-Request-Id, X-RateLimit-Limit, X-RateLimit-Remaining, X-RateLimit-Reset, Retry-After',
            'Vary' => 'Origin',
        ];
    }

    /** @param array<string,mixed> $client */
    public function originAllowed(?string $origin, array $client): bool
    {
        $origin = PartnerApiConfig::origin($origin);
        if ($origin === null) return true; // server-to-server callers send no Origin
        return in_array($origin, (array) ($client['origins'] ?? []), true);
    }

    /** @return array{ok:bool,client:?array<string,mixed>,error:?string} */
    public function authenticate(?string $key): array
    {
        if (!$this->config->enabled()) return ['ok' => false, 'client' => null, 'error' => 'partner_api_disabled'];
        if ($key === null || trim($key) === '') return ['ok' => false, 'client' => null, 'error' => 'api_key_required'];
        $client = $this->config->findByKey($key);
        if ($client === null) return ['ok' => false, 'client' => null, 'error' => 'api_key_invalid'];
        return ['ok' => true, 'client' => $client, 'error' => null];
    }

    /**
     * Fixed one-minute window counter per client. The counter file is written
     * under lock, and the throttle fails open when storage is not writable so a
     * full disk never takes the calculator offline.
     *
     * @param array<string,mixed> $client
     * @return array{allowed:bool,limit:int,remaining:int,reset:int}
     */
    public function throttle(array $client): array
    {
        $limit = max(1, (int) ($client['rate_limit_per_minute'] ?? 60));
        $now = time();
        $window = intdiv($now, 60);
        $reset = 60 - ($now % 60);
        $dir = rtrim($this->storageDir, '/\\') . '/rate';
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            return ['allowed' => true, 'limit' => $limit, 'remaining' => $limit, 'reset' => $reset];
        }
        $id = (string) preg_replace('/[^a-z0-9_]/', '', strtolower((string) ($client['id'] ?? 'unknown')));
        $file = $dir . '/' . $id . '-' . $window . '.json';
        $handle = @fopen($file, 'c+');
        if ($handle === false) return ['allowed' => true, 'limit' => $limit, 'remaining' => $limit, 'reset' => $reset];
        $count = 0;
        if (flock($handle, LOCK_EX)) {
            $raw = stream_get_contents($handle);
            $data = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
            $count = is_array($data) ? (int) ($data['count'] ?? 0) : 0;
            $count++;
            ftruncate($handle, 0);
            rewind($handle);
            fwrite($handle, (string) json_encode(['count' => $count, 'client' => $id, 'window' => $window]));
            fflush($handle);
            flock($handle, LOCK_UN);
        }
        fclose($handle);
        $this->collectGarbage($dir, $window);
        return ['allowed' => $count <= $limit, 'limit' => $limit, 'remaining' => max(0, $limit - $count), 'reset' => $reset];
    }

    private function collectGarbage(string $dir, int $window): void
    {
        if (random_int(1, 100) !== 1) return;
        foreach (glob($dir . '/*.json') ?: [] as $file) {
            $parts = explode('-', basename($file, '.json'));
            $stamp = (int) ($parts[1] ?? 0);
            if ($stamp > 0 && $stamp < $window - 5) @unlink($file);
        }
    }
}
