<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/testing/TestWorkspace.php';
require_once __DIR__ . '/testing/ProcessRunner.php';

use Noel\Testing\TestWorkspace;

/** Start children with known PHP modules, even when the host has no php.ini. */
function testPhpCommand(): array
{
    $directory = ini_get('extension_dir');
    if (PHP_OS_FAMILY === 'Windows' && !is_dir((string) $directory)) {
        $directory = dirname(PHP_BINARY) . '/ext';
    }
    $command = [PHP_BINARY, '-n', '-d', 'display_errors=stderr', '-d', 'log_errors=0'];
    foreach (['pdo', 'openssl', 'fileinfo', 'mbstring', 'zip', 'curl', 'soap', 'sodium', 'dom', 'xml',
        'simplexml', 'xmlreader', 'xmlwriter', 'ctype', 'iconv', 'bcmath', 'tokenizer', 'pdo_mysql', 'pdo_sqlite'] as $extension) {
        $name = PHP_OS_FAMILY === 'Windows' ? 'php_' . $extension . '.dll' : $extension . '.so';
        $file = rtrim((string) $directory, '/\\') . '/' . $name;
        if (is_file($file)) { $command[] = '-d'; $command[] = 'extension=' . $file; }
    }
    return $command;
}

function testChildEnvironment(): array
{
    $environment = [];
    foreach (['SystemRoot', 'SYSTEMROOT', 'WINDIR', 'PATH', 'PATHEXT', 'COMSPEC', 'TEMP', 'TMP',
        'TMPDIR', 'HOME', 'USERPROFILE', 'LANG', 'LC_ALL'] as $name) {
        $value = getenv($name);
        if ($value !== false) $environment[$name] = $value;
    }
    return $environment + ['APP_ENV'=>'testing', 'AUTH_ENVIRONMENT'=>'testing',
        'INTEGRATIONS_GREENPAY_TRANSFERS_ENABLED'=>'0', 'FINANCE_GREENPAY_TRANSFERS_ENABLED'=>'0', 'TZ'=>'UTC'];
}

/** @return array{exit_code:int,output:string,duration_ms:int} */
function runTestProcess(array $command, string $cwd, array $environment, int $timeout = 90): array
{
    return Noel\Testing\ProcessRunner::run($command,$cwd,$environment,$timeout);
}

$project = dirname(__DIR__);
$options = ['lint'=>false, 'service'=>null, 'mysql-bin'=>null, 'release-dir'=>null, 'pdf-runtime-zip'=>null, 'report'=>$project . '/build/test-results/latest.json'];
foreach (array_slice($argv, 1) as $argument) {
    if ($argument === '--lint') $options['lint'] = true;
    elseif (str_starts_with($argument, '--service=')) $options['service'] = substr($argument, 10);
    elseif (str_starts_with($argument, '--report=')) $options['report'] = substr($argument, 9);
    elseif (str_starts_with($argument, '--mysql-bin=')) $options['mysql-bin'] = substr($argument, 12);
    elseif (str_starts_with($argument, '--release-dir=')) $options['release-dir'] = substr($argument, 14);
    elseif (str_starts_with($argument, '--pdf-runtime-zip=')) $options['pdf-runtime-zip'] = substr($argument, 18);
    elseif ($argument === '--help') {
        echo "php tools/test.php [--lint] [--service=loans] [--report=path.json] [--mysql-bin=Windows-MariaDB-bin] [--release-dir=validated-release-directory] [--pdf-runtime-zip=verified-runtime-zip]\n";
        exit(0);
    } else { fwrite(STDERR, "Unknown option: $argument\n"); exit(2); }
}
if ($options['service'] !== null && !in_array($options['service'], TestWorkspace::SERVICES, true)) {
    fwrite(STDERR, "Unknown service.\n"); exit(2);
}
if($options['release-dir']!==null&&$options['mysql-bin']===null){fwrite(STDERR,"--release-dir requires --mysql-bin\n");exit(2);}
if($options['pdf-runtime-zip']!==null&&$options['mysql-bin']===null){fwrite(STDERR,"--pdf-runtime-zip requires --mysql-bin\n");exit(2);}
$php = testPhpCommand();
$environment = testChildEnvironment();
$preflight = runTestProcess([...$php, '-r', 'echo json_encode(["version"=>PHP_VERSION,"extensions"=>get_loaded_extensions()]);'], $project, $environment);
$runtime = json_decode($preflight['output'], true);
if ($preflight['exit_code'] !== 0 || !is_array($runtime)) {
    fwrite(STDERR, "PHP extension startup failed:\n" . $preflight['output']); exit(2);
}
$required = ['PDO', 'pdo_sqlite', 'pdo_mysql', 'openssl', 'fileinfo', 'mbstring', 'zip', 'curl', 'soap', 'sodium', 'dom'];
$missing = array_diff(array_map('strtolower', $required), array_map('strtolower', $runtime['extensions']));
if ($missing !== []) { fwrite(STDERR, 'Missing PHP modules: ' . implode(', ', $missing) . "\n"); exit(2); }
echo 'PHP ' . $runtime['version'] . "; isolated code snapshot; no installed configs or storage.\n";

$report = ['generated_at'=>gmdate('c'), 'runtime'=>$runtime, 'isolated'=>true, 'scripts'=>[], 'lint'=>null];
$workspace = null;
$failed = 0;
try {
    $workspace = TestWorkspace::create($project);
    // Descendant test state remains inside this parent's marker-checked cleanup root,
    // even when a Windows timeout prevents the child's finally block from running.
    $childTemporary=$workspace->root().'/runtime-tmp';
    if(!mkdir($childTemporary,0700))throw new RuntimeException('Cannot create owned child temporary directory');
    foreach(['TEMP','TMP','TMPDIR']as$key)$environment[$key]=$childTemporary;
    $jobs = [];
    foreach (['tooling.php', 'parity.php', 'release.php', 'process-supervision.php', 'installation-repair.php', 'standalone-renderer-version.php', 'cooperation-form-contract.php'] as $test) {
        if (is_file($project . '/tests/' . $test)) $jobs['project/' . $test] = $project . '/tests/' . $test;
    }
    foreach (TestWorkspace::SERVICES as $service) {
        if ($options['service'] !== null && $options['service'] !== $service) continue;
        $root = $workspace->root() . '/domains/' . $service . '.noeel.ir/public_html';
        if (!is_dir($root . '/tests')) throw new RuntimeException('Missing service test directory: ' . $service);
        $jobs[$service . '/run.php'] = $root . '/tests/run.php';
        foreach (glob($root . '/tests/*.php') ?: [] as $test) {
            $name = basename($test);
            if (in_array($name, ['run.php', 'Assertions.php', 'TestCase.php', 'production-activation-smoke.php'], true)
                || str_starts_with($name, 'validate-')) continue;
            $jobs[$service . '/' . $name] = $test;
        }
    }
    if($options['mysql-bin']!==null)$jobs['project/merchant-to-grant-mysql.php']=$project.'/tests/integration/merchant-to-grant.php';
    if($options['mysql-bin']!==null)$jobs['project/role-workflow.php']=$project.'/tests/integration/role-workflow.php';
    if($options['mysql-bin']!==null)$jobs['project/cooperation-forms.php']=$project.'/tests/integration/role-workflow.php';
    if($options['release-dir']!==null)$jobs['project/hosting-release.php']=$project.'/tests/integration/hosting-release.php';
    foreach ($jobs as $name => $file) {
        $extra=$name==='project/merchant-to-grant-mysql.php'?['--mysql-bin='.$options['mysql-bin']]:[];
        if($name==='project/role-workflow.php'){
            $extra=['--mysql-bin='.$options['mysql-bin'],'--report='.$project.'/build/test-results/role-workflow.json'];
            if($options['pdf-runtime-zip']!==null)$extra[]='--pdf-runtime-zip='.(realpath($options['pdf-runtime-zip'])?:$options['pdf-runtime-zip']);
        }
        if($name==='project/hosting-release.php')$extra=['--mysql-bin='.$options['mysql-bin'],'--release-dir='.(realpath($options['release-dir'])?:$options['release-dir']),'--report='.$project.'/build/test-results/hosting-release.json'];
        if($name==='project/cooperation-forms.php')$extra=['--mysql-bin='.$options['mysql-bin'],'--scenario=cooperation-form','--report='.$project.'/build/test-results/cooperation-forms.json'];
        $result = runTestProcess([...$php, $file,...$extra], dirname($file, 2), $environment,in_array($name,['project/hosting-release.php','project/role-workflow.php','project/cooperation-forms.php'],true)?600:($extra!==[]?180:90));
        $report['scripts'][$name] = $result;
        $ok = $result['exit_code'] === 0;
        echo ($ok ? '[PASS] ' : '[FAIL] ') . $name . ' (' . $result['duration_ms'] . "ms)\n";
        if (preg_match_all('/^\[SKIP\].*$/m', $result['output'], $skips)) {
            foreach ($skips[0] as $skip) echo '  ' . $skip . "\n";
        }
        if (!$ok) { $failed++; echo $result['output'] . "\n"; }
    }
    if ($options['lint']) {
        $files = [];
        foreach (TestWorkspace::SERVICES as $service) {
            $root = $workspace->root() . '/domains/' . $service . '.noeel.ir/public_html';
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) if ($file->isFile() && $file->getExtension() === 'php') $files[] = $file->getPathname();
        }
        foreach (['tools', 'tests'] as $folder) {
            $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($project . '/' . $folder, FilesystemIterator::SKIP_DOTS));
            foreach ($iterator as $file) if ($file->isFile() && $file->getExtension() === 'php') $files[] = $file->getPathname();
        }
        $lintFailures = [];
        foreach ($files as $file) {
            $result = runTestProcess([...$php, '-l', $file], $project, $environment);
            if ($result['exit_code'] !== 0) $lintFailures[$file] = $result['output'];
        }
        $report['lint'] = ['checked'=>count($files), 'failures'=>$lintFailures];
        $failed += count($lintFailures);
        echo 'Lint: ' . count($files) . ' files, ' . count($lintFailures) . " failures.\n";
    }
} catch (Throwable $error) {
    $failed++;
    $report['runner_error'] = $error->getMessage();
    fwrite(STDERR, '[FAIL] Runner: ' . $error->getMessage() . "\n");
} finally {
    if ($workspace !== null) $workspace->close();
}
$report['failed_scripts_or_checks'] = $failed;
$target = (string) $options['report'];
if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true) && !is_dir(dirname($target))) {
    fwrite(STDERR, "Cannot create result directory.\n"); exit(2);
}
file_put_contents($target, json_encode($report, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR) . "\n", LOCK_EX);
echo 'Result: ' . count($report['scripts']) . " scripts, $failed failing checks. Report: $target\n";
exit($failed === 0 ? 0 : 1);
