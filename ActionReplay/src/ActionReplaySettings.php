<?php declare(strict_types=1);

namespace Modules\ActionReplay;

use Silent\Core\Module\Params\Param;

/** Module-wide settings of ActionReplay (bin/silent module:settings ActionReplay, the CRM) */
final class ActionReplaySettings
{
    public function __construct(
        #[Param('Default speed', 'Speed of a replay that does not give one: 2 plays twice as fast', min: 0.05, max: 20)]
        public float $defaultSpeed = 1.0,

        #[Param('Navigation timeout', 'Seconds a replay waits for a recorded navigation, when it does not give its own', min: 0)]
        public float $navigationTimeout = 15.0,

        #[Param('Max recording seconds', 'A recording stops by itself after this many seconds, unless Record gives its own (empty: until Stop)', min: 1)]
        public ?float $maxRecordingSeconds = null,

        #[Param('Keep recordings', 'When a recording is saved, delete the oldest beyond this many (empty: keep them all)', min: 1)]
        public ?int $keepRecordings = null,
    ) {}
}
