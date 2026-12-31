<?php declare(strict_types=1);

namespace Modules\FingerprintAnalyzer;

/**
 * Local HTTP server (php -S) that both browsers open. It must be reachable from the host
 * (real Chrome) and from the Selenium container, so it binds to the docker0 bridge address,
 * which containers see as host.docker.internal.
 *
 * The page is plain http, so both browsers get the same --unsafely-treat-insecure-origin-as-secure
 * switch for it; otherwise secure-context APIs (userAgentData, mediaDevices, ...) would be missing.
 */
final class CollectorServer
{
    public const DEFAULT_PORT = 8765;

    /** @var resource|null */
    private $process = null;
    private string $resultsDir;

    public function __construct(
        private readonly string $host,
        private readonly int $port,
        private readonly string $resourcesDir,
    ) {
        $this->resultsDir = sys_get_temp_dir() . '/silent-fp-' . bin2hex(random_bytes(4));
    }

    /** Address of the docker0 bridge, overridable with SILENT_FP_HOST */
    public static function detectHost(): string
    {
        if ($host = getenv('SILENT_FP_HOST')) {
            return $host;
        }

        $output = @shell_exec('ip -4 -o addr show docker0 2>/dev/null');
        if (is_string($output) && preg_match('/inet (\d+\.\d+\.\d+\.\d+)/', $output, $m)) {
            return $m[1];
        }

        return '172.17.0.1';
    }

    public static function detectPort(): int
    {
        return (int) (getenv('SILENT_FP_PORT') ?: self::DEFAULT_PORT);
    }

    public static function origin(): string
    {
        return sprintf('http://%s:%d', self::detectHost(), self::detectPort());
    }

    public function start(): void
    {
        mkdir($this->resultsDir, 0700, true);

        $this->process = proc_open(
            [PHP_BINARY, '-S', sprintf('%s:%d', $this->host, $this->port), $this->resourcesDir . '/router.php'],
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', $this->resultsDir . '/server.log', 'w']],
            $pipes,
            null,
            [
                'SILENT_FP_RESULTS' => $this->resultsDir,
                'SILENT_FP_COLLECTOR' => $this->resourcesDir . '/collector.js',
            ] + getenv(),
        );

        $deadline = microtime(true) + 5;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen($this->host, $this->port, $errno, $error, 0.2);
            if ($socket) {
                fclose($socket);
                return;
            }
            if (!proc_get_status($this->process)['running']) {
                break;
            }
            usleep(100_000);
        }

        $log = @file_get_contents($this->resultsDir . '/server.log') ?: '';
        $this->stop();
        throw new \RuntimeException(sprintf("Collector server did not start on %s:%d\n%s", $this->host, $this->port, $log));
    }

    public function pageUrl(string $id): string
    {
        return sprintf('http://%s:%d/?id=%s', $this->host, $this->port, $id);
    }

    /** @return array<string, mixed> */
    public function waitForResult(string $id, int $timeoutSec = 60): array
    {
        $file = $this->resultsDir . '/' . $id . '.json';
        $deadline = time() + $timeoutSec;

        while (time() < $deadline) {
            clearstatcache(true, $file);
            if (is_file($file)) {
                $data = json_decode((string) file_get_contents($file), true);
                if (is_array($data)) {
                    if (isset($data['__error'])) {
                        throw new \RuntimeException(sprintf('Collector failed in "%s": %s', $id, $data['__error']));
                    }
                    return $data;
                }
            }
            usleep(200_000);
        }

        throw new \RuntimeException(sprintf('No fingerprint from "%s" within %d s', $id, $timeoutSec));
    }

    public function stop(): void
    {
        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
            $this->process = null;
        }

        foreach (glob($this->resultsDir . '/*') ?: [] as $file) {
            @unlink($file);
        }
        @rmdir($this->resultsDir);
    }

    public function __destruct()
    {
        $this->stop();
    }
}
