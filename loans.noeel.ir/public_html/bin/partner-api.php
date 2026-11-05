<?php
declare(strict_types=1);

/**
 * Partner calculator API — client provisioning tool.
 *
 *   php bin/partner-api.php create --label="نام سایت" --origin=https://site.example [--origin=...] [--rate=60]
 *   php bin/partner-api.php list
 *   php bin/partner-api.php revoke p_xxxxxxxxxxxx
 *   php bin/partner-api.php enable
 *   php bin/partner-api.php disable
 *
 * The registry is written to config/partner-api.local.php with mode 0600 and
 * only stores the SHA-256 hash of each key. A key is printed exactly once, at
 * creation time; it can never be recovered from the file afterwards.
 */

require_once dirname(__DIR__) . '/src/PartnerApi/PartnerApiConfig.php';

use Babanoell\Loans\PartnerApi\PartnerApiConfig;

$root = dirname(__DIR__);
$file = $root . '/' . PartnerApiConfig::FILE;

$load = static function () use ($file): array {
    if (!is_file($file)) return ['enabled' => false, 'clients' => []];
    $data = (static fn (string $path): mixed => require $path)($file);
    if (!is_array($data)) return ['enabled' => false, 'clients' => []];
    return ['enabled' => (bool) ($data['enabled'] ?? false), 'clients' => is_array($data['clients'] ?? null) ? $data['clients'] : []];
};

$save = static function (array $data) use ($file): void {
    $dir = dirname($file);
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        fwrite(STDERR, "پوشهٔ config قابل ساخت نیست.\n");
        exit(1);
    }
    ksort($data['clients']);
    $php = "<?php\ndeclare(strict_types=1);\n\n// Private partner API clients. Never commit or ship this file.\nreturn " . var_export($data, true) . ";\n";
    $temp = $file . '.tmp';
    if (file_put_contents($temp, $php, LOCK_EX) === false || !rename($temp, $file)) {
        fwrite(STDERR, "نوشتن فایل تنظیمات ناموفق بود.\n");
        exit(1);
    }
    @chmod($file, 0600);
};

$option = static function (string $name): array {
    $values = [];
    foreach ($_SERVER['argv'] ?? [] as $argument) {
        if (is_string($argument) && str_starts_with($argument, '--' . $name . '=')) $values[] = substr($argument, strlen($name) + 3);
    }
    return $values;
};

$command = strtolower(trim((string) ($_SERVER['argv'][1] ?? '')));
$usage = "دستورهای موجود:\n  create --label=\"...\" --origin=https://site.example [--origin=...] [--rate=60]\n  list\n  revoke <client_id>\n  enable\n  disable\n";

if ($command === 'create') {
    $labels = $option('label');
    $label = trim((string) ($labels[0] ?? ''));
    // Count characters without requiring ext-mbstring: the provisioning tool must
    // run on bare PHP builds, where the service itself is never executed.
    $labelLength = $label === '' ? 0 : preg_match_all('/./us', $label);
    if ($label === '' || $labelLength === false || $labelLength > 100) {
        fwrite(STDERR, "برچسب کلید (--label) لازم است و باید حداکثر ۱۰۰ نویسه باشد.\n");
        exit(1);
    }
    $origins = [];
    foreach ($option('origin') as $raw) {
        $origin = PartnerApiConfig::origin($raw);
        if ($origin === null) {
            fwrite(STDERR, "دامنهٔ نامعتبر: {$raw} — قالب درست: https://site.example\n");
            exit(1);
        }
        $origins[$origin] = $origin;
    }
    if ($origins === []) {
        fwrite(STDERR, "حداقل یک --origin لازم است تا فراخوان مرورگری از آن دامنه مجاز شود.\n");
        exit(1);
    }
    $rates = $option('rate');
    $rate = filter_var($rates[0] ?? 60, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 600]]);
    if ($rate === false) {
        fwrite(STDERR, "سقف درخواست در دقیقه باید عددی بین ۱ تا ۶۰۰ باشد.\n");
        exit(1);
    }
    $data = $load();
    do {
        $id = 'p_' . bin2hex(random_bytes(6));
    } while (isset($data['clients'][$id]));
    $key = 'nk_live_' . bin2hex(random_bytes(24));
    $data['clients'][$id] = [
        'label' => $label,
        'key_hash' => hash('sha256', $key),
        'origins' => array_values($origins),
        'rate_limit_per_minute' => (int) $rate,
        'created_at' => gmdate('c'),
    ];
    $data['enabled'] = true;
    $save($data);
    echo "کلید ساخته شد. این مقدار فقط همین یک بار نمایش داده می‌شود:\n\n";
    echo "client_id: {$id}\n";
    echo "label: {$label}\n";
    echo "origins: " . implode(', ', array_values($origins)) . "\n";
    echo "rate_limit_per_minute: " . (int) $rate . "\n";
    echo "api_key: {$key}\n\n";
    echo "این کلید را در ابزار مدیریت رازهای سایت مقصد نگه دارید و در چت یا فایل عمومی قرار ندهید.\n";
    exit(0);
}

if ($command === 'list') {
    $data = $load();
    echo 'status: ' . ($data['enabled'] ? 'enabled' : 'disabled') . "\n";
    echo 'file: ' . (is_file($file) ? $file : 'ندارد') . "\n";
    if ($data['clients'] === []) {
        echo "کلاینتی ثبت نشده است.\n";
        exit(0);
    }
    foreach ($data['clients'] as $id => $client) {
        printf(
            "%s | %s | origins: %s | rate: %s/min | created: %s\n",
            $id,
            (string) ($client['label'] ?? ''),
            implode(', ', (array) ($client['origins'] ?? [])),
            (string) ($client['rate_limit_per_minute'] ?? 60),
            (string) ($client['created_at'] ?? ''),
        );
    }
    exit(0);
}

if ($command === 'revoke') {
    $id = trim((string) ($_SERVER['argv'][2] ?? ''));
    $data = $load();
    if (!isset($data['clients'][$id])) {
        fwrite(STDERR, "کلاینتی با این شناسه پیدا نشد.\n");
        exit(1);
    }
    unset($data['clients'][$id]);
    $save($data);
    echo "کلید {$id} باطل شد.\n";
    exit(0);
}

if ($command === 'enable' || $command === 'disable') {
    $data = $load();
    $data['enabled'] = $command === 'enable';
    $save($data);
    echo $command === 'enable' ? "API محاسبه‌گر برای سامانه‌های بیرونی فعال شد.\n" : "API محاسبه‌گر برای سامانه‌های بیرونی غیرفعال شد.\n";
    exit(0);
}

fwrite(STDERR, $usage);
exit($command === '' ? 0 : 1);
