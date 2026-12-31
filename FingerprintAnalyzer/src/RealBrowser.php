<?php declare(strict_types=1);

namespace Modules\FingerprintAnalyzer;

/**
 * Starts the locally installed Chrome the way a user would: headful, fresh temporary profile,
 * no remote debugging and no automation switches (remote debugging alone already turns
 * navigator.webdriver on). The page it opens posts its own fingerprint to the CollectorServer.
 */
final class RealBrowser
{
    /** @var resource|null */
    private $process = null;
    private ?string $profileDir = null;
    /** @var string[] */
    private array $arguments = [];

    public function __construct(private readonly string $binary) {}

    /** @param string[] $extraArguments */
    public function open(string $url, array $extraArguments = []): void
    {
        if (!is_executable($this->binary)) {
            throw new \RuntimeException(sprintf('Chrome binary "%s" is not executable', $this->binary));
        }

        $this->profileDir = sys_get_temp_dir() . '/silent-real-chrome-' . bin2hex(random_bytes(4));
        mkdir($this->profileDir, 0700, true);

        $this->arguments = [
            '--user-data-dir=' . $this->profileDir,
            '--no-first-run',
            '--no-default-browser-check',
            ...$extraArguments,
        ];

        $this->process = proc_open(
            [$this->binary, ...$this->arguments, $url],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );

        if (!is_resource($this->process)) {
            throw new \RuntimeException('Unable to start Chrome');
        }
    }

    /** Switches the browser was started with (the binary path and URL left out) */
    public function arguments(): array
    {
        return $this->arguments;
    }

    public function version(): string
    {
        $output = trim((string) shell_exec(escapeshellarg($this->binary) . ' --version 2>/dev/null'));

        return preg_match('/(\d+\.\d+\.\d+\.\d+)/', $output, $m) ? 'Chrome/' . $m[1] : $output;
    }

    public function close(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process); // SIGTERM: Chrome shuts down cleanly
            $deadline = microtime(true) + 5;
            while (proc_get_status($this->process)['running'] && microtime(true) < $deadline) {
                usleep(100_000);
            }
            if (proc_get_status($this->process)['running']) {
                proc_terminate($this->process, 9);
            }
            proc_close($this->process);
            $this->process = null;
        }

        if ($this->profileDir !== null) {
            usleep(300_000); // let child processes release the profile
            $this->removeDir($this->profileDir);
            $this->profileDir = null;
        }
    }

    public function __destruct()
    {
        $this->close();
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        $items = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }
}
