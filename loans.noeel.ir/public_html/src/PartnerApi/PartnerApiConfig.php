<?php
declare(strict_types=1);

namespace Babanoell\Loans\PartnerApi;

/**
 * Reads the private partner API client registry.
 *
 * The registry lives in config/partner-api.local.php (never shipped in release
 * packages). Only the SHA-256 hash of every API key is stored, so reading the
 * file never reveals a usable credential.
 */
final class PartnerApiConfig
{
    public const FILE = 'config/partner-api.local.php';

    /** @var array{enabled:bool,clients:array<string,mixed>}|null */
    private ?array $data = null;

    public function __construct(private readonly string $file, private readonly ?string $enabledOverride = null) {}

    public static function forRoot(string $root, ?string $enabledOverride = null): self
    {
        return new self(rtrim($root, '/\\') . '/' . self::FILE, $enabledOverride);
    }

    public function file(): string
    {
        return $this->file;
    }

    /** @return array{enabled:bool,clients:array<string,mixed>} */
    public function data(): array
    {
        if ($this->data !== null) return $this->data;
        if (!is_file($this->file)) return $this->data = ['enabled' => false, 'clients' => []];
        $loaded = (static function (string $path): mixed {
            return require $path;
        })($this->file);
        if (!is_array($loaded)) return $this->data = ['enabled' => false, 'clients' => []];
        $clients = is_array($loaded['clients'] ?? null) ? $loaded['clients'] : [];
        return $this->data = ['enabled' => (bool) ($loaded['enabled'] ?? false), 'clients' => $clients];
    }

    public function enabled(): bool
    {
        if ($this->enabledOverride !== null) {
            $value = strtolower(trim($this->enabledOverride));
            if ($value !== '') return in_array($value, ['1', 'on', 'true', 'yes', 'enabled'], true);
        }
        return (bool) ($this->data()['enabled'] ?? false);
    }

    /** @return array<string,array{id:string,label:string,key_hash:string,origins:array<int,string>,rate_limit_per_minute:int,created_at:?string}> */
    public function clients(): array
    {
        $out = [];
        foreach ((array) ($this->data()['clients'] ?? []) as $id => $client) {
            if (!is_string($id) || preg_match('/^p_[a-f0-9]{12}$/D', $id) !== 1 || !is_array($client)) continue;
            $hash = $client['key_hash'] ?? null;
            if (!is_string($hash) || preg_match('/^[a-f0-9]{64}$/D', $hash) !== 1) continue;
            $origins = [];
            foreach ((array) ($client['origins'] ?? []) as $origin) {
                $normalized = self::origin($origin);
                if ($normalized !== null) $origins[$normalized] = $normalized;
            }
            $rate = filter_var($client['rate_limit_per_minute'] ?? 60, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 600]]);
            $out[$id] = [
                'id' => $id,
                'label' => is_string($client['label'] ?? null) && trim((string) $client['label']) !== '' ? trim((string) $client['label']) : $id,
                'key_hash' => $hash,
                'origins' => array_values($origins),
                'rate_limit_per_minute' => $rate === false ? 60 : (int) $rate,
                'created_at' => is_string($client['created_at'] ?? null) ? $client['created_at'] : null,
            ];
        }
        return $out;
    }

    /** @return array{id:string,label:string,key_hash:string,origins:array<int,string>,rate_limit_per_minute:int,created_at:?string}|null */
    public function findByKey(string $key): ?array
    {
        $key = trim($key);
        if (preg_match('/^nk_(?:live|test)_[a-f0-9]{48}$/D', $key) !== 1) return null;
        $hash = hash('sha256', $key);
        $match = null;
        // Full scan: an early return would leak, through timing, which client matched.
        foreach ($this->clients() as $client) {
            if (hash_equals($client['key_hash'], $hash)) $match = $client;
        }
        return $match;
    }

    /** @return array<int,string> */
    public function allOrigins(): array
    {
        $origins = [];
        foreach ($this->clients() as $client) foreach ($client['origins'] as $origin) $origins[$origin] = $origin;
        return array_values($origins);
    }

    /** Canonical browser origin, or null when the value is not a bare http(s) origin. */
    public static function origin(mixed $value): ?string
    {
        if (!is_string($value)) return null;
        $value = rtrim(trim($value), '/');
        if ($value === '' || strlen($value) > 120) return null;
        $parts = parse_url($value);
        if (!is_array($parts) || !isset($parts['scheme'], $parts['host'])) return null;
        $scheme = strtolower((string) $parts['scheme']);
        $host = strtolower((string) $parts['host']);
        if (!in_array($scheme, ['https', 'http'], true)) return null;
        if ($scheme === 'http' && !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)) return null;
        if (isset($parts['path']) && $parts['path'] !== '' && $parts['path'] !== '/') return null;
        if (isset($parts['query']) || isset($parts['fragment']) || isset($parts['user']) || isset($parts['pass'])) return null;
        return $scheme . '://' . $host . (isset($parts['port']) ? ':' . (int) $parts['port'] : '');
    }
}
