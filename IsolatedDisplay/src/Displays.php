<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

/**
 * The displays of the sessions: which session is on which display, from :10 up. A display ends with
 * the browser on it (Display::startForSession), its record goes with it the next time the list is read.
 * Kept in var/isolated-display/displays.json, under a lock: two sessions created at once never take
 * the same number.
 */
final class Displays
{
    public const FIRST = 10;
    public const LAST = 99;

    private readonly string $file;
    private readonly string $lock;

    public function __construct(?string $dir = null)
    {
        $dir ??= IsolatedDisplay::sharedDir(null, true);
        $this->file = $dir . '/displays.json';
        $this->lock = $dir . '/displays.lock';
    }

    /**
     * Starts a display of its own for a session about to be created: the lowest free number. The
     * connection returned holds the display until the browser is on it.
     *
     * @return array{0: Display, 1: X11}
     */
    public function open(string $backend = 'xorg'): array
    {
        return $this->locked(function (array &$records) use ($backend): array {
            for ($number = self::FIRST; $number <= self::LAST; $number++) {
                $display = new Display(":$number");
                if (isset($records[$display->display]) || $display->pid() !== null || file_exists($display->socket())) {
                    continue;
                }
                $x11 = $display->startForSession($backend);
                $records[$display->display] = ['session' => null, 'backend' => $backend, 'started' => time()];

                return [$display, $x11];
            }

            throw new \RuntimeException(sprintf('No free display from :%d to :%d', self::FIRST, self::LAST));
        });
    }

    /** Records the session the display was started for */
    public function bind(string $display, string $sessionId): void
    {
        $this->locked(function (array &$records) use ($display, $sessionId): void {
            if (isset($records[$display])) {
                $records[$display]['session'] = $sessionId;
            }
        });
    }

    /** @return array<string, array{session: ?string, backend: string, started: int}> the displays running, by display */
    public function all(): array
    {
        return $this->locked(static fn (array &$records): array => $records);
    }

    /** The display of a session, null when it has none of its own */
    public function of(string $sessionId): ?string
    {
        foreach ($this->all() as $display => $record) {
            if ($record['session'] === $sessionId) {
                return $display;
            }
        }

        return null;
    }

    /**
     * Runs $change on the records of the displays still running, then saves them
     *
     * @template T
     * @param callable(array<string, array<string, mixed>>&): T $change
     * @return T
     */
    private function locked(callable $change): mixed
    {
        $lock = fopen($this->lock, 'c');
        if ($lock === false || !flock($lock, LOCK_EX)) {
            throw new \RuntimeException("Cannot lock {$this->lock}");
        }

        try {
            $records = is_file($this->file) ? (json_decode((string) file_get_contents($this->file), true) ?: []) : [];
            // the browser went, its display with it
            $records = array_filter($records, static fn (array $r, string $display): bool => (new Display($display))->isRunning(), ARRAY_FILTER_USE_BOTH);

            $result = $change($records);

            ksort($records, SORT_NATURAL);
            file_put_contents($this->file, json_encode($records, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), LOCK_EX);

            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}
