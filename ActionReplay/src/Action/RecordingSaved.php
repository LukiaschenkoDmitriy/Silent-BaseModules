<?php declare(strict_types=1);

namespace Modules\ActionReplay\Action;

final class RecordingSaved
{
    public function __construct(
        /** Name of the recording, as action-replay.play takes it */
        public readonly string $name,
        public readonly string $path,
        /** Events recorded: input, text and navigations */
        public readonly int $events,
        public readonly int $durationMs,
        public readonly int $moves,
        public readonly int $clicks,
        public readonly int $keys,
    ) {}
}
