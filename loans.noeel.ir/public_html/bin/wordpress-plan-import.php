<?php
declare(strict_types=1);
// Private one-shot CLI import of the WordPress installment plans. No browser route.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('UTC');
umask(0077);
$root = dirname(__DIR__);

if (($argv[1] ?? '') === '--check') {
    echo json_encode([
        'php' => PHP_VERSION,
        'default_source' => is_file($root.'/storage/wordpress-plans.json'),
        'bootstrap' => is_file($root.'/bootstrap.php'),
        'storage_writable' => is_writable($root.'/storage'),
    ], JSON_UNESCAPED_SLASHES), "\n";
    exit;
}

$dryRun = in_array('--dry-run', $argv, true);
$update = in_array('--update', $argv, true);
$source = null;
foreach (array_slice($argv, 1) as $argument) {
    if ($argument !== '' && !str_starts_with($argument, '--')) { $source = $argument; break; }
}
$source = $source ?? $root.'/storage/wordpress-plans.json';
$logPath = $root.'/storage/wordpress-plan-import.log';

$entry = ['ok' => false, 'service' => 'loans', 'job' => 'wordpress-plan-import', 'at' => gmdate('c'), 'source' => $source, 'dry_run' => $dryRun];

try {
    if (!is_file($source)) throw new RuntimeException('Plan reference file not found.');
    $payload = json_decode((string) file_get_contents($source), true, 512, JSON_THROW_ON_ERROR);
    $plans = is_array($payload['plans'] ?? null) ? $payload['plans'] : [];
    $allowed = array_map('intval', (array) ($payload['allowed_plan_ids'] ?? []));
    if ($plans === [] || $allowed === []) throw new RuntimeException('Plan reference file has no plans or no allowed plan ids.');

    require $root.'/bootstrap.php';
    $pdo->exec("SET time_zone = '+00:00'");
    $service = new Babanoell\Loans\Service\PlanService($repository, new Babanoell\Loans\Domain\PlanSettingsValidator());
    $actor = 'system:wordpress-import';
    $find = $pdo->prepare('SELECT id,status FROM installment_plans WHERE code=:code LIMIT 1');

    $results = [];
    foreach ($plans as $plan) {
        $wordpressId = (int) ($plan['wp_id'] ?? 0);
        if (!in_array($wordpressId, $allowed, true)) continue;
        $input = Babanoell\Loans\Domain\WordpressPlanMapper::toPlanInput($plan);
        $targetStatus = !empty($plan['is_active']) ? 'active' : 'inactive';
        $find->execute([':code' => $input['code']]);
        $existing = $find->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($existing !== null && !$update) {
            $results[] = ['code' => $input['code'], 'action' => 'skipped', 'reason' => 'exists', 'id' => $existing['id'], 'status' => $existing['status']];
            continue;
        }
        if ($dryRun) {
            $results[] = ['code' => $input['code'], 'action' => $existing === null ? 'would-create' : 'would-update', 'name' => $input['name'], 'status' => $targetStatus,
                'min_amount' => $input['settings']['min_amount'], 'max_amount' => $input['settings']['max_amount'],
                'installments' => $input['settings']['active_installments'] ?? []];
            continue;
        }

        $planId = $existing['id'] ?? null;
        if ($planId === null) {
            $created = $service->create($actor, $input);
            $planId = (string) $created['id'];
            $action = 'created';
        } else {
            $service->revise((string) $planId, $actor, $input);
            $action = 'updated';
        }
        $created2 = $service->status((string) $planId, $targetStatus);
        $results[] = ['code' => $input['code'], 'action' => $action, 'id' => $planId, 'status' => $created2['status'] ?? $targetStatus,
            'min_amount' => $input['settings']['min_amount'], 'max_amount' => $input['settings']['max_amount']];
    }

    $entry['ok'] = true;
    $entry['results'] = $results;
    $entry['counts'] = array_count_values(array_map(static fn (array $r): string => (string) $r['action'], $results));
} catch (Throwable $e) {
    $entry['error_type'] = get_class($e);
    $entry['error'] = $e->getMessage();
}

$line = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n";
$log = @fopen($logPath, 'ab');
if ($log !== false) {
    try { @chmod($logPath, 0600); if (flock($log, LOCK_EX)) { fwrite($log, $line); fflush($log); flock($log, LOCK_UN); } }
    finally { fclose($log); }
}
echo $line;
exit($entry['ok'] ? 0 : 1);
