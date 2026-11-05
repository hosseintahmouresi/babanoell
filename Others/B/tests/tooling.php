<?php
declare(strict_types=1);

$implementation = dirname(__DIR__) . '/tools/testing/TestWorkspace.php';
$failures = 0;
function checkTooling(bool $condition, string $message): void
{
    if (!$condition) throw new RuntimeException($message);
}
function toolingCase(string $name, callable $test): void
{
    global $failures;
    try { $test(); echo "[PASS] $name\n"; }
    catch (Throwable $error) { $failures++; echo "[FAIL] $name: {$error->getMessage()}\n"; }
}
function removeToolingFixture(string $path): void
{
    if (!str_starts_with($path, sys_get_temp_dir() . '/noel-tooling-fixture-')) {
        throw new RuntimeException('Refusing to clean an unowned fixture');
    }
    if (!is_dir($path)) return;
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($iterator as $item) {
        $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
    }
    rmdir($path);
}

toolingCase('isolated test workspace implementation exists', function () use ($implementation): void {
    checkTooling(is_file($implementation), 'TestWorkspace is not implemented');
});
if (!is_file($implementation)) exit(1);
require_once $implementation;

$fixture = sys_get_temp_dir() . '/noel-tooling-fixture-' . bin2hex(random_bytes(8));
$workspace = null;
try {
    $service = $fixture . '/domains/loans.noeel.ir/public_html';
    foreach (['src/Storage', 'tests', 'config', 'database/migrations', 'public/assets', 'storage/private', 'storage/backups'] as $directory) {
        mkdir($service . '/' . $directory, 0700, true);
    }
    mkdir($fixture . '/database', 0700, true);
    file_put_contents($service . '/src/Example.php', '<?php return 42;');
    file_put_contents($service . '/src/Storage/Example.php', '<?php return 84;');
    file_put_contents($service . '/bootstrap.php', '<?php');
    file_put_contents($service . '/tests/run.php', '<?php');
    file_put_contents($service . '/config/version.php', "<?php return ['service'=>'loans'];");
    file_put_contents($service . '/config/local.env.example.php', '<?php return [];');
    file_put_contents($service . '/config/local.env.php', '<?php return ["secret"=>"installed-only"];');
    file_put_contents($service . '/config/local.env.php.backup', 'installed-only');
    file_put_contents($service . '/.env', 'SECRET=installed-only');
    file_put_contents($service . '/storage/private/document.pdf', 'private-upload');
    file_put_contents($service . '/storage/backups/backup.zip', 'private-backup');
    file_put_contents($service . '/public/assets/font.woff2', 'font-bytes');
    file_put_contents($service . '/database/migrations/001.sql', 'CREATE TABLE example(id INTEGER);');
    file_put_contents($fixture . '/database/installed.sql', 'private-dump');

    toolingCase('workspace copies executable fixtures and assets but excludes installed data', function () use ($fixture, $service, &$workspace): void {
        $workspace = Noel\Testing\TestWorkspace::create($fixture);
        $copy = $workspace->root() . '/domains/loans.noeel.ir/public_html';
        checkTooling(file_get_contents($copy . '/src/Example.php') === '<?php return 42;', 'source code missing');
        checkTooling(is_file($copy . '/src/Storage/Example.php'), 'Storage source namespace was confused with runtime storage');
        checkTooling(is_file($copy . '/tests/run.php'), 'test entry missing');
        checkTooling(is_file($copy . '/config/local.env.example.php'), 'safe example missing');
        checkTooling(is_file($copy . '/database/migrations/001.sql'), 'SQL migration missing');
        checkTooling(file_get_contents($copy . '/public/assets/font.woff2') === 'font-bytes', 'asset missing');
        foreach (['config/local.env.php', 'config/local.env.php.backup', '.env', 'storage'] as $excluded) {
            checkTooling(!file_exists($copy . '/' . $excluded), 'installed state copied: ' . $excluded);
        }
        checkTooling(!file_exists($workspace->root() . '/database/installed.sql'), 'database dump copied');
        checkTooling(file_get_contents($service . '/config/local.env.php') !== '', 'original config was changed');
    });

    toolingCase('workspace cleanup refuses a changed ownership marker', function () use (&$workspace): void {
        checkTooling($workspace !== null, 'workspace unavailable');
        $marker = $workspace->root() . '/.noel-test-owner';
        $owner = (string) file_get_contents($marker);
        file_put_contents($marker, 'someone-else');
        $refused = false;
        try { $workspace->close(); } catch (RuntimeException) { $refused = true; }
        checkTooling($refused && is_dir($workspace->root()), 'foreign workspace was removed');
        file_put_contents($marker, $owner);
    });

    toolingCase('workspace cleanup removes only its copy and is repeatable', function () use ($service, &$workspace): void {
        checkTooling($workspace !== null, 'workspace unavailable');
        $copy = $workspace->root();
        $workspace->close();
        $workspace->close();
        checkTooling(!file_exists($copy), 'temporary workspace was not removed');
        checkTooling(is_file($service . '/config/local.env.php'), 'original source was removed');
    });

    toolingCase('workspace rejects a directory without project code', function () use ($fixture): void {
        $rejected = false;
        try { Noel\Testing\TestWorkspace::create($fixture . '/database'); }
        catch (InvalidArgumentException) { $rejected = true; }
        checkTooling($rejected, 'invalid source accepted');
    });
} finally {
    if ($workspace !== null) $workspace->close();
    removeToolingFixture($fixture);
}
echo "Tooling: $failures failed\n";
exit($failures === 0 ? 0 : 1);
