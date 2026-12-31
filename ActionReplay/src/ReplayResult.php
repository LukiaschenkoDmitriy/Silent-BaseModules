<?php declare(strict_types=1);

namespace Modules\ActionReplay;

final class ReplayResult
{
    /** @param array{width: int, height: int} $viewport */
    public function __construct(
        /** Events replayed: input, text and navigations */
        public readonly int $events,
        /** Input events sent as W3C actions */
        public readonly int $sent,
        /** Keys without a WebDriver equivalent (dead keys, media keys) */
        public readonly int $skipped,
        /** Recorded navigations that did not happen by themselves and were opened by URL */
        public readonly int $forcedNavigations,
        public readonly float $recordedMs,
        public readonly float $playedMs,
        /** Most a batch started behind the recorded time; later pauses were shortened to catch up */
        public readonly float $maxLateMs,
        public readonly array $viewport,
        /** Mouse samples left out to keep the recorded time (see ReplayOptions::allMoves) */
        public readonly int $thinned = 0,
        /** What one action costs in chromedriver, in milliseconds */
        public readonly float $tickMs = 0.0,
        /** Stopped before its end (a Stop): played events of events */
        public readonly bool $stopped = false,
        /** Events replayed before it ended or stopped */
        public readonly int $played = 0,
    ) {}
}
