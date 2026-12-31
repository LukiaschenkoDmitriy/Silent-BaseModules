<?php declare(strict_types=1);

namespace Modules\ActionReplay;

use Silent\Core\Project;

/**
 * A command of the module that runs in the background of an open session (a recording, a replay):
 * bin/silent <command> in its own process, one of a kind per session. The command writes its state
 * to a status file (--status-file) and stops once a stop file is there (--stop-file).
 *
 * var/action-replay/live/<session>/<kind>/  status.json (running, done, failed), stop, command.log
 */
final class LiveTask
{
    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';

    public function __construct(private readonly string $kind, private readonly string $sessionId) {}

    public function dir(): string
    {
        return ActionReplay::varDir() . '/live/' . self::safe($this->sessionId) . '/' . self::safe($this->kind);
    }

    /** @return ?array<string, mixed> the last state the command wrote */
    public function status(): ?array
    {
        $file = $this->dir() . '/status.json';
        $status = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($status) ? $status : null;
    }

    /** It runs now: its process says so and lives */
    public function running(): bool
    {
        $status = $this->status();

        return ($status['state'] ?? null) === self::RUNNING && self::alive((int) ($status['pid'] ?? 0));
    }

    /** It said it runs, and its process is gone: it ended without a word */
    public function lost(): bool
    {
        $status = $this->status();

        return ($status['state'] ?? null) === self::RUNNING && !self::alive((int) ($status['pid'] ?? 0));
    }

    /**
     * Starts bin/silent $command in the background and waits until it runs (or already ended)
     *
     * @param list<string> $command the command and its arguments, after bin/silent
     * @return array<string, mixed> its status
     */
    public function start(array $command, float $timeout = 20.0): array
    {
        if ($this->running()) {
            throw new \RuntimeException(sprintf('A %s runs in this session already: stop it first', $this->kind));
        }
        $dir = $this->dir();
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot make $dir");
        }
        @unlink("$dir/stop");
        @unlink("$dir/status.json");

        self::detached(
            [PHP_BINARY, Project::dir() . '/vendor/bin/silent', ...$command, '--session=' . $this->sessionId, '--no-interaction',
                '--stop-file=' . "$dir/stop", '--status-file=' . "$dir/status.json"],
            Project::dir(),
            "$dir/command.log",
        );

        $until = microtime(true) + $timeout;
        while (microtime(true) < $until) {
            $status = $this->status();
            if (($status['state'] ?? null) === self::FAILED) {
                throw new \RuntimeException(sprintf('The %s did not start: %s', $this->kind, $status['error'] ?? 'see ' . "$dir/command.log"));
            }
            if (in_array($status['state'] ?? null, [self::RUNNING, self::DONE], true)) {
                return $status;
            }
            usleep(150_000);
        }

        throw new \RuntimeException(sprintf('The %s did not start in %ds: see %s', $this->kind, (int) $timeout, "$dir/command.log"));
    }

    /**
     * Asks it to stop and waits until it ended
     *
     * @return array<string, mixed> its last status: done or failed
     */
    public function stop(float $timeout = 60.0): array
    {
        if (($this->status()['state'] ?? null) !== self::RUNNING) {
            throw new \RuntimeException(sprintf('No %s runs in this session', $this->kind));
        }
        touch($this->dir() . '/stop');

        $until = microtime(true) + $timeout;
        while (microtime(true) < $until) {
            $status = $this->status();
            if (($status['state'] ?? null) !== self::RUNNING) {
                return $status ?? [];
            }
            if (!self::alive((int) ($status['pid'] ?? 0))) {
                throw new \RuntimeException(sprintf('The %s ended without a word: see %s/command.log', $this->kind, $this->dir()));
            }
            usleep(150_000);
        }

        throw new \RuntimeException(sprintf('The %s did not stop in %ds', $this->kind, (int) $timeout));
    }

    /**
     * What a command writes to its status file: the state, with its pid and when it started
     *
     * @return \Closure(array<string, mixed>): void
     */
    public static function writer(?string $statusFile): \Closure
    {
        $since = time();

        return static function (array $state) use ($statusFile, $since): void {
            if ($statusFile === null) {
                return;
            }
            file_put_contents($statusFile . '.tmp', json_encode($state + ['pid' => getmypid(), 'since' => $since, 'at' => time()], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
            rename($statusFile . '.tmp', $statusFile);
        };
    }

    private static function alive(int $pid): bool
    {
        return $pid > 0 && is_dir("/proc/$pid");
    }

    private static function safe(string $name): string
    {
        return (string) preg_replace('/[^\w-]/', '_', $name);
    }

    /**
     * Its own session (setsid), none of the files of this process: started from the API server it
     * would else hold its listening socket
     *
     * @param list<string> $command
     */
    private static function detached(array $command, string $cwd, string $log): void
    {
        $closeInherited = 'for fd in /proc/$$/fd/*; do fd=${fd##*/}; [ "$fd" -gt 2 ] && eval "exec $fd>&-" 2>/dev/null; done';
        $script = sprintf(
            '%s; cd %s && exec setsid %s > %s 2>&1 < /dev/null',
            $closeInherited,
            escapeshellarg($cwd),
            implode(' ', array_map('escapeshellarg', $command)),
            escapeshellarg($log),
        );
        exec(sprintf('bash -c %s > /dev/null 2>&1 &', escapeshellarg($script)));
    }
}
