<?php
declare(strict_types=1);

namespace Noel\Testing;

use FilesystemIterator;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

/** Copies application code, never an installed service's configuration or storage. */
final class TestWorkspace
{
    public const SERVICES = ['identity', 'loans', 'documents', 'partners', 'finance', 'panel', 'integrations'];
    private bool $closed = false;

    private function __construct(private readonly string $path, private readonly string $owner) {}

    public static function create(string $projectRoot): self
    {
        $source = realpath($projectRoot);
        if ($source === false || !is_dir($source . '/domains')) {
            throw new InvalidArgumentException('Expected a project root containing domains/');
        }
        $owner = bin2hex(random_bytes(16));
        $path = rtrim(sys_get_temp_dir(), '/\\') . '/noel-tests-' . $owner;
        if (!mkdir($path, 0700)) throw new RuntimeException('Cannot create isolated test workspace');
        $workspace = new self($path, $owner);
        if (file_put_contents($path . '/.noel-test-owner', $owner, LOCK_EX) !== strlen($owner)) {
            rmdir($path);
            throw new RuntimeException('Cannot mark isolated test workspace');
        }
        try {
            foreach (self::SERVICES as $service) {
                $relative = '/domains/' . $service . '.noeel.ir/public_html';
                $serviceRoot = $source . $relative;
                if (!is_dir($serviceRoot)) continue;
                $destination = $path . $relative;
                if (!mkdir($destination, 0700, true)) throw new RuntimeException('Cannot create service snapshot');
                foreach (new FilesystemIterator($serviceRoot, FilesystemIterator::SKIP_DOTS) as $entry) {
                    $name = $entry->getFilename();
                    if ($entry->isLink() || !self::safeName($name)) continue;
                    if ($entry->isDir()) {
                        if (!in_array($name, ['src', 'public', 'tests', 'database', 'config', 'bin'], true)) continue;
                        self::copyDirectory($entry->getPathname(), $destination . '/' . $name);
                    } elseif (in_array(strtolower($entry->getExtension()), ['php', 'md', 'json', 'txt'], true) || $name === '.htaccess') {
                        self::copyFile($entry->getPathname(), $destination . '/' . $name);
                    }
                }
            }
            return $workspace;
        } catch (\Throwable $error) {
            $workspace->close();
            throw $error;
        }
    }

    public function root(): string { return $this->path; }

    public function close(): void
    {
        if ($this->closed) return;
        $temporary = str_replace('\\', '/', rtrim((string) realpath(sys_get_temp_dir()), '/\\'));
        $actual = realpath($this->path);
        $expected = $temporary . '/noel-tests-' . $this->owner;
        if ($actual === false || str_replace('\\', '/', $actual) !== $expected || is_link($this->path)) {
            throw new RuntimeException('Refusing to remove an unowned test workspace');
        }
        $marker = $this->path . '/.noel-test-owner';
        if (!is_file($marker) || is_link($marker) || !hash_equals($this->owner, (string) file_get_contents($marker))) {
            throw new RuntimeException('Test workspace ownership marker changed');
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $entry) {
            $removed = $entry->isDir() && !$entry->isLink()
                ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            if (!$removed) throw new RuntimeException('Could not clean test workspace');
        }
        if (!rmdir($this->path)) throw new RuntimeException('Could not remove test workspace');
        $this->closed = true;
    }

    private static function safeName(string $name): bool
    {
        $lower = strtolower($name);
        if($lower==='service-auth.local.php'||str_starts_with($lower,'.service-auth-repair'))return false;
        if ($lower === 'local.env.example.php' || $lower === '.env.example') return true;
        return $lower !== '.git' && $lower !== 'vendor'
            && !str_starts_with($lower, 'local.env.') && !str_starts_with($lower, '.env')
            && !preg_match('/\.(?:bak|backup|log|zip|sql\.gz|pem|key)$/i', $name);
    }

    private static function copyDirectory(string $source, string $destination): void
    {
        if (!mkdir($destination, 0700, true) && !is_dir($destination)) {
            throw new RuntimeException('Cannot create test snapshot directory');
        }
        foreach (new FilesystemIterator($source, FilesystemIterator::SKIP_DOTS) as $entry) {
            if ($entry->isLink() || !self::safeName($entry->getFilename())) continue;
            $target = $destination . '/' . $entry->getFilename();
            $entry->isDir() ? self::copyDirectory($entry->getPathname(), $target)
                : self::copyFile($entry->getPathname(), $target);
        }
    }

    private static function copyFile(string $source, string $destination): void
    {
        if (!copy($source, $destination)) throw new RuntimeException('Cannot copy test source file');
        @chmod($destination, 0600);
    }
}
