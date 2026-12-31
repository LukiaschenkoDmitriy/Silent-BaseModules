<?php declare(strict_types=1);

namespace Modules\ActionReplay\Action;

final class RecordingStarted
{
    public function __construct(
        /** Name of the recording, as action-replay.play takes it */
        public readonly string $name,
        /** The session it records */
        public readonly string $session,
    ) {}
}
