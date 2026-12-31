<?php declare(strict_types=1);

namespace Modules\ActionReplay;

use Silent\Core\Command\CDP\Input\InputInsertTextCDP;
use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\Command\W3C\Actions\ReleaseActionsCommand;
use Silent\Core\Command\W3C\Document\ExecuteScriptCommand;
use Silent\Core\Command\W3C\Navigation\GetCurrentUrlCommand;
use Silent\Core\Command\W3C\Navigation\NavigateToCommand;
use Silent\Core\Command\W3C\Window\GetWindowRectCommand;
use Silent\Core\Command\W3C\Window\SetWindowRectCommand;
use Silent\Core\DTO\Window\WindowRect;
use Silent\Core\WebDriver\WebDriverInterface;

/**
 * Replays a Recording in a WebDriver session.
 *
 * Mouse, wheel and keys become W3C actions (POST /actions), so chromedriver dispatches them as
 * trusted input, every recorded mouse sample included. Each event is one tick; a "none" source
 * holds the recorded pause after it. Long recordings are sent in batches, and a scheduler keeps
 * them on the recorded clock: when a request ran late, the following pauses are shortened.
 *
 * Text from an IME or a paste is inserted with Input.insertText. A recorded navigation is a sync
 * point: the replay waits for the page to get there, and opens the URL itself if it does not.
 */
final class Replayer
{
    private const INPUT = ['move', 'down', 'up', 'wheel', 'keydown', 'keyup'];

    /** WebDriver key codes of named keys (W3C WebDriver, "Keyboard actions") */
    private const KEYS = [
        'Cancel' => "\u{E001}", 'Help' => "\u{E002}", 'Backspace' => "\u{E003}", 'Tab' => "\u{E004}", 'Clear' => "\u{E005}",
        'Enter' => "\u{E007}", 'Shift' => "\u{E008}", 'Control' => "\u{E009}", 'Alt' => "\u{E00A}", 'Pause' => "\u{E00B}",
        'Escape' => "\u{E00C}", ' ' => "\u{E00D}", 'PageUp' => "\u{E00E}", 'PageDown' => "\u{E00F}", 'End' => "\u{E010}",
        'Home' => "\u{E011}", 'ArrowLeft' => "\u{E012}", 'ArrowUp' => "\u{E013}", 'ArrowRight' => "\u{E014}", 'ArrowDown' => "\u{E015}",
        'Insert' => "\u{E016}", 'Delete' => "\u{E017}", 'Meta' => "\u{E03D}",
        'F1' => "\u{E031}", 'F2' => "\u{E032}", 'F3' => "\u{E033}", 'F4' => "\u{E034}", 'F5' => "\u{E035}", 'F6' => "\u{E036}",
        'F7' => "\u{E037}", 'F8' => "\u{E038}", 'F9' => "\u{E039}", 'F10' => "\u{E03A}", 'F11' => "\u{E03B}", 'F12' => "\u{E03C}",
    ];
    /** Right-hand modifiers and numpad keys have codes of their own */
    private const CODES = [
        'ShiftRight' => "\u{E050}", 'ControlRight' => "\u{E051}", 'AltRight' => "\u{E052}", 'MetaRight' => "\u{E053}",
        'NumpadEnter' => "\u{E007}",
    ];

    private float $clockStart;
    private float $speed;
    private int $forced = 0;
    private int $skipped = 0;
    private int $sent = 0;
    private float $maxLate = 0.0;
    /** Milliseconds chromedriver spends per tick beyond the pauses, learned from the previous batches */
    private float $overhead = 0.0;
    private int $thinned = 0;
    private float $batchPauses = 0.0;
    private int $batchTicks = 0;
    private float $lastX = -1;
    private float $lastY = -1;
    /** @var array{width: int, height: int}|null */
    private ?array $bounds = null;

    /**
     * @param \Closure(int $done, int $total): void|null $progress
     * @param \Closure(): bool|null $shouldStop asked between events: true ends the replay there
     */
    public function play(WebDriverInterface $webdriver, Recording $recording, ReplayOptions $options = new ReplayOptions(), ?\Closure $progress = null, ?\Closure $shouldStop = null): ReplayResult
    {
        $stopped = false;
        $this->speed = $options->speed;
        $this->forced = $this->skipped = $this->sent = 0;
        $this->maxLate = 0.0;
        $this->overhead = 0.0;
        $this->thinned = 0;
        $this->lastX = $this->lastY = -1;

        if ($options->openUrl && $recording->url() !== null) {
            $webdriver->executeW3C(new NavigateToCommand($recording->url()));
        }
        $viewport = $options->resize ? $this->fitViewport($webdriver, $recording->viewport()) : $this->currentViewport($webdriver);
        $this->bounds = $viewport;

        $events = array_values(array_filter($recording->events, fn (array $e): bool => $this->isReplayed($e)));
        $total = count($events);
        $this->clockStart = microtime(true) * 1000;

        try {
            for ($i = 0; $i < $total;) {
                if ($shouldStop !== null && $shouldStop()) {
                    $stopped = true;
                    break;
                }
                $event = $events[$i];

                if ($event['type'] === 'text') {
                    $this->waitUntil($event['t']);
                    $webdriver->executeCDP(new InputInsertTextCDP((string) $event['text']));
                    $i++;
                } elseif ($event['type'] === 'navigate') {
                    $this->waitUntil($event['t']);
                    $this->syncNavigation($webdriver, $event, $options);
                    $i++;
                } else {
                    // a batch of input up to the next text/navigate event
                    $batch = [];
                    // a short first batch measures what an action costs before the long ones
                    $size = $this->overhead > 0.0 ? $options->batchSize : min($options->batchSize, 50);
                    // a replay that can be stopped sends at most about a second at once: Stop and the progress follow
                    $span = $shouldStop !== null ? 1000.0 : INF;
                    while ($i < $total && count($batch) < $size && in_array($events[$i]['type'], self::INPUT, true)
                        && ($batch === [] || $events[$i]['t'] - $batch[0]['t'] <= $span)) {
                        $batch[] = $events[$i++];
                    }
                    $next = $events[$i]['t'] ?? null;
                    if (!$options->allMoves) {
                        $batch = $this->thin($batch, $this->late($batch[0]['t']));
                    }
                    $this->waitUntil($batch[0]['t']);
                    $sources = $this->actions($batch, $next);
                    $started = microtime(true) * 1000;
                    $webdriver->executeW3C(new PerformActionsCommand($sources));
                    $this->learnOverhead(microtime(true) * 1000 - $started);
                    $this->sent += count($batch);
                }

                if ($progress !== null) {
                    $progress($i, $total);
                }
            }
        } finally {
            try {
                $webdriver->executeW3C(new ReleaseActionsCommand());
            } catch (\Throwable) {
                // the session is gone
            }
        }

        return new ReplayResult(
            events: $total,
            sent: $this->sent,
            skipped: $this->skipped,
            forcedNavigations: $this->forced,
            recordedMs: $recording->duration() / $this->speed,
            playedMs: microtime(true) * 1000 - $this->clockStart,
            maxLateMs: $this->maxLate,
            viewport: $viewport,
            thinned: $this->thinned,
            tickMs: $this->overhead,
            stopped: $stopped,
            played: $i ?? 0,
        );
    }

    /** @param array<string, mixed> $event */
    private function isReplayed(array $event): bool
    {
        if ($event['type'] === 'keydown' || $event['type'] === 'keyup') {
            // IME keys are replayed as the composed text, Ctrl+V as the pasted text
            if (!empty($event['ime']) || !empty($event['paste'])) {
                return false;
            }
            if ($this->keyValue($event) === null) {
                $this->skipped++;
                return false;
            }

            return true;
        }

        return in_array($event['type'], ['move', 'down', 'up', 'wheel', 'text', 'navigate'], true);
    }

    /**
     * One tick per event: the event on its source, the pause until the next event on the "none" source.
     *
     * @param list<array<string, mixed>> $batch
     * @return list<array<string, mixed>>
     */
    private function actions(array $batch, ?float $nextBatchT): array
    {
        $mouse = $keys = $wheel = $timer = [];
        $idle = ['type' => 'pause', 'duration' => 0];

        // the pauses of this batch absorb the lateness of the previous requests
        $debt = max(0.0, $this->late($batch[0]['t']));
        $this->maxLate = max($this->maxLate, $debt);

        $this->batchPauses = 0.0;
        $this->batchTicks = 0;
        $tick = function (?array $m, ?array $k, ?array $w, float $pause) use (&$mouse, &$keys, &$wheel, &$timer, $idle): void {
            // every tick costs chromedriver some time of its own: take it off the pause
            $pause = (int) round(max(0.0, $pause - $this->overhead));
            $mouse[] = $m ?? $idle;
            $keys[] = $k ?? $idle;
            $wheel[] = $w ?? $idle;
            $timer[] = ['type' => 'pause', 'duration' => $pause];
            $this->batchPauses += $pause;
            $this->batchTicks++;
        };

        foreach ($batch as $n => $event) {
            $nextT = $batch[$n + 1]['t'] ?? $nextBatchT;
            $pause = $nextT === null ? 0.0 : max(0.0, ($nextT - $event['t']) / $this->speed);
            $cut = min($pause, $debt);
            $pause -= $cut;
            $debt -= $cut;

            switch ($event['type']) {
                case 'move':
                    $tick($this->move($event), null, null, $pause);
                    break;
                case 'down':
                case 'up':
                    if ($this->lastX !== $this->clampX($event['x']) || $this->lastY !== $this->clampY($event['y'])) {
                        $tick($this->move($event), null, null, 0);
                    }
                    $tick(['type' => $event['type'] === 'down' ? 'pointerDown' : 'pointerUp', 'button' => (int) $event['button']], null, null, $pause);
                    break;
                case 'wheel':
                    $tick(null, null, [
                        'type' => 'scroll', 'origin' => 'viewport', 'duration' => 0,
                        'x' => (int) $this->clampX($event['x']), 'y' => (int) $this->clampY($event['y']),
                        'deltaX' => (int) round($event['dx']), 'deltaY' => (int) round($event['dy']),
                    ], $pause);
                    break;
                case 'keydown':
                case 'keyup':
                    $tick(null, ['type' => $event['type'] === 'keydown' ? 'keyDown' : 'keyUp', 'value' => $this->keyValue($event)], null, $pause);
                    break;
            }
        }

        return [
            ['type' => 'pointer', 'id' => 'action-replay-mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => $mouse],
            ['type' => 'key', 'id' => 'action-replay-keys', 'actions' => $keys],
            ['type' => 'wheel', 'id' => 'action-replay-wheel', 'actions' => $wheel],
            ['type' => 'none', 'id' => 'action-replay-clock', 'actions' => $timer],
        ];
    }

    /**
     * chromedriver dispatches a mouse event in a few milliseconds at best, while a mouse reports up to
     * 1000 samples a second. Moves closer together than that cost are left out, so the replay keeps
     * the recorded time; buttons, keys, wheel and the last move before them are always kept.
     *
     * @param list<array<string, mixed>> $batch
     * @return list<array<string, mixed>>
     */
    private function thin(array $batch, float $lateMs): array
    {
        if ($this->overhead <= 0.0) {
            return $batch;
        }

        // in recorded milliseconds; when behind, fewer samples until the replay catches up
        $minGap = $this->overhead * $this->speed * (1 + min(3.0, max(0.0, $lateMs) / 250));
        $kept = [];
        $lastT = null;
        foreach ($batch as $n => $event) {
            $lastOfPath = ($batch[$n + 1]['type'] ?? null) !== 'move';
            if ($event['type'] === 'move' && !$lastOfPath && $lastT !== null && $event['t'] - $lastT < $minGap) {
                $this->thinned++;
                continue;
            }
            $kept[] = $event;
            $lastT = $event['t'];
        }

        return $kept;
    }

    private function learnOverhead(float $elapsedMs): void
    {
        if ($this->batchTicks < 20) {
            return; // too few ticks to tell the request latency from the per-tick cost
        }
        $perTick = max(0.0, ($elapsedMs - $this->batchPauses) / $this->batchTicks);
        $this->overhead = $this->overhead === 0.0 ? $perTick : 0.5 * $this->overhead + 0.5 * $perTick;
    }

    /** @param array<string, mixed> $event */
    private function move(array $event): array
    {
        $this->lastX = $this->clampX($event['x']);
        $this->lastY = $this->clampY($event['y']);

        return ['type' => 'pointerMove', 'origin' => 'viewport', 'duration' => 0, 'x' => (int) $this->lastX, 'y' => (int) $this->lastY];
    }

    // The pointer must stay inside the viewport: moves recorded outside the window are clamped
    private function clampX(float|int $x): float
    {
        return (float) max(0, min(($this->bounds['width'] ?? PHP_INT_MAX) - 1, (int) round($x)));
    }

    private function clampY(float|int $y): float
    {
        return (float) max(0, min(($this->bounds['height'] ?? PHP_INT_MAX) - 1, (int) round($y)));
    }

    /** @param array<string, mixed> $event */
    private function keyValue(array $event): ?string
    {
        $key = (string) ($event['key'] ?? '');
        $code = (string) ($event['code'] ?? '');

        if (isset(self::CODES[$code])) {
            return self::CODES[$code];
        }
        if (isset(self::KEYS[$key])) {
            return self::KEYS[$key];
        }
        // a printable character (any layout)
        if (mb_strlen($key) === 1) {
            return $key;
        }

        return null; // Dead, Unidentified, media keys, ...
    }

    /** @param array<string, mixed> $event */
    private function syncNavigation(WebDriverInterface $webdriver, array $event, ReplayOptions $options): void
    {
        $want = $this->comparableUrl((string) $event['url']);
        $deadline = microtime(true) + $options->navigationTimeout;

        do {
            try {
                if ($this->comparableUrl((string) $webdriver->executeW3C(new GetCurrentUrlCommand())) === $want) {
                    return;
                }
            } catch (\Throwable) {
                // the page is changing
            }
            usleep(150_000);
        } while (microtime(true) < $deadline);

        if ($options->forceNavigation && empty($event['sameDocument'])) {
            $webdriver->executeW3C(new NavigateToCommand((string) $event['url']));
            $this->forced++;
        }
    }

    /** Scheme, host and path: query strings and fragments often carry per-visit tokens */
    private function comparableUrl(string $url): string
    {
        $parts = parse_url($url);

        return ($parts['scheme'] ?? '') . '://' . ($parts['host'] ?? '') . (isset($parts['port']) ? ':' . $parts['port'] : '') . rtrim($parts['path'] ?? '/', '/');
    }

    /** Milliseconds the replay is behind the recorded time $t */
    private function late(float $t): float
    {
        return microtime(true) * 1000 - $this->clockStart - $t / $this->speed;
    }

    private function waitUntil(float $t): void
    {
        $early = -$this->late($t);
        if ($early > 0) {
            usleep((int) ($early * 1000));
        }
    }

    /**
     * @param array{width: int, height: int, outerWidth?: int, outerHeight?: int}|null $want
     * @return array{width: int, height: int}
     */
    private function fitViewport(WebDriverInterface $webdriver, ?array $want): array
    {
        $current = $this->currentViewport($webdriver);
        if ($want === null || ($current['width'] === (int) $want['width'] && $current['height'] === (int) $want['height'])) {
            return $current;
        }

        // two passes: window decorations may change with the size
        for ($pass = 0; $pass < 2; $pass++) {
            /** @var WindowRect $rect */
            $rect = $webdriver->executeW3C(new GetWindowRectCommand());
            $webdriver->executeW3C(new SetWindowRectCommand(new WindowRect(
                width: (int) $rect->width + (int) $want['width'] - $current['width'],
                height: (int) $rect->height + (int) $want['height'] - $current['height'],
            )));
            $current = $this->currentViewport($webdriver);
            if ($current['width'] === (int) $want['width'] && $current['height'] === (int) $want['height']) {
                break;
            }
        }

        return $current;
    }

    /** @return array{width: int, height: int} */
    private function currentViewport(WebDriverInterface $webdriver): array
    {
        $size = (array) $webdriver->executeW3C(new ExecuteScriptCommand('return [window.innerWidth, window.innerHeight];'));

        return ['width' => (int) ($size[0] ?? 0), 'height' => (int) ($size[1] ?? 0)];
    }
}
