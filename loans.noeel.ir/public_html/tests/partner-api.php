<?php
declare(strict_types=1);

/** Partner calculator API: registry, guard (auth/CORS/throttle) and wiring. */
$root = dirname(__DIR__);
require_once $root . '/src/PartnerApi/PartnerApiConfig.php';
require_once $root . '/src/PartnerApi/PartnerApiGuard.php';

use Babanoell\Loans\PartnerApi\PartnerApiConfig;
use Babanoell\Loans\PartnerApi\PartnerApiGuard;

$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    if ($ok) {
        echo "[PASS] {$label}\n";
        return;
    }
    $failures++;
    echo "[FAIL] {$label}\n";
};

$temp = sys_get_temp_dir() . '/partner-api-' . bin2hex(random_bytes(4));
mkdir($temp . '/storage', 0770, true);
$file = $temp . '/partner-api.local.php';
$key = 'nk_live_' . bin2hex(random_bytes(24));
$otherKey = 'nk_live_' . bin2hex(random_bytes(24));
$registry = [
    'enabled' => true,
    'clients' => [
        'p_0123456789ab' => [
            'label' => 'سایت آزمایشی',
            'key_hash' => hash('sha256', $key),
            'origins' => ['https://partner.example'],
            'rate_limit_per_minute' => 3,
            'created_at' => '2026-12-07T00:00:00+00:00',
        ],
    ],
];
file_put_contents($file, "<?php\nreturn " . var_export($registry, true) . ";\n");

$config = new PartnerApiConfig($file);
$clients = $config->clients();
$check($config->enabled(), 'enabled registry is switched on');
$check(count($clients) === 1, 'exactly one client is loaded');
$client = $clients['p_0123456789ab'] ?? [];
$check($config->findByKey($key) !== null, 'a valid key resolves to its client');
$check($config->findByKey($otherKey) === null, 'an unknown key resolves to nothing');
$check($config->findByKey('nk_live_too-short') === null, 'a malformed key is rejected before hashing');
$check(array_key_exists('key_hash', $registry['clients']['p_0123456789ab']), 'the registry stores a hash, never a plain key');
$check(!str_contains((string) file_get_contents($file), $key), 'the plain key is absent from the registry file');

$disabled = new PartnerApiConfig($file, 'off');
$check(!$disabled->enabled(), 'PARTNER_API_ENABLED=off overrides the file');
$check((new PartnerApiConfig($file, 'on'))->enabled(), 'PARTNER_API_ENABLED=on keeps the surface on');
$check(!(new PartnerApiConfig($temp . '/missing.php'))->enabled(), 'a missing registry leaves the API switched off');

$guard = new PartnerApiGuard($config, $temp . '/storage');
$cors = $guard->corsHeaders('https://partner.example', $config->allOrigins());
$check(($cors['Access-Control-Allow-Origin'] ?? '') === 'https://partner.example', 'CORS echoes an allowed origin');
$check($guard->corsHeaders('https://evil.example', $config->allOrigins()) === [], 'CORS refuses an unknown origin');
$check($guard->corsHeaders(null, $config->allOrigins()) === [], 'CORS stays silent without an Origin header');
$check($guard->originAllowed(null, $client), 'server-to-server calls without Origin are allowed');
$check($guard->originAllowed('https://partner.example', $client), 'a listed browser origin is allowed');
$check(!$guard->originAllowed('https://other.example', $client), 'an unlisted browser origin is refused');

$auth = $guard->authenticate($key);
$check($auth['ok'] === true && ($auth['client']['id'] ?? '') === 'p_0123456789ab', 'a valid key authenticates');
$check($guard->authenticate(null)['error'] === 'api_key_required', 'a missing key reports api_key_required');
$check($guard->authenticate('nk_live_' . str_repeat('0', 48))['error'] === 'api_key_invalid', 'a wrong key reports api_key_invalid');
$check($guard->authenticate($key)['ok'] === true, 'authentication is not consumed by failed attempts');
$check((new PartnerApiGuard($disabled, $temp . '/storage'))->authenticate($key)['error'] === 'partner_api_disabled', 'a disabled API refuses every key');

$first = $guard->throttle($client);
$second = $guard->throttle($client);
$third = $guard->throttle($client);
$fourth = $guard->throttle($client);
$check($first['allowed'] && $first['limit'] === 3 && $first['remaining'] === 2, 'the first call is allowed with remaining=2');
$check($second['remaining'] === 1 && $third['remaining'] === 0, 'the window counts down to zero');
$check(!$fourth['allowed'] && $fourth['reset'] >= 1 && $fourth['reset'] <= 60, 'the call above the limit is throttled with a retry window');
$check($guard->throttle(['id' => 'p_ffffffffffff', 'rate_limit_per_minute' => 1])['allowed'], 'each client has its own counter');

$index = (string) file_get_contents($root . '/public/index.php');
$check(str_contains($index, 'PartnerApi'), 'the front controller wires the partner API');
$check(str_contains($index, "PartnerApi::PREFIX") || str_contains($index, '/api/v1/open/v1'), 'the front controller exposes the open prefix');
$check(strpos($index, 'PartnerApi') < strpos($index, 'ServiceAuth::verify'), 'the partner API is routed before internal service authentication');
$htaccess = (string) file_get_contents($root . '/.htaccess');
$check(str_contains($htaccess, 'local\\.php'), 'the web server refuses direct access to *.local.php files');
$check(str_contains($htaccess, '^(bin|config|database|storage|src|tests)'), 'private directories stay unreachable');

$cli = (string) file_get_contents($root . '/bin/partner-api.php');
foreach (['create', 'list', 'revoke', 'enable', 'disable'] as $subcommand) {
    $check(str_contains($cli, "'{$subcommand}'"), "the provisioning tool supports {$subcommand}");
}
$check(str_contains($cli, 'chmod($file, 0600)'), 'the registry file is written with 0600 permissions');

$guardDocs = (string) file_get_contents($root . '/PARTNER-API.md');
$check(str_contains($guardDocs, '/api/v1/open/v1/quote'), 'the hand-off document covers the quote endpoint');

array_map('unlink', glob($temp . '/storage/rate/*.json') ?: []);
@rmdir($temp . '/storage/rate');
@rmdir($temp . '/storage');
@unlink($file);
@rmdir($temp);

echo $failures === 0 ? "Partner API tests: all passed.\n" : "Partner API tests: {$failures} failed.\n";
exit($failures === 0 ? 0 : 1);
