<?php declare(strict_types=1);

namespace Modules\ActionReplay\Action;

use Modules\ActionReplay\ActionReplay;
use Modules\ActionReplay\RecordingStore;
use Modules\ActionReplay\ReplayOptions;
use Silent\Core\Module\Params\Param;

/** What PlayRecording plays, and how */
final class PlayRecordingParams
{
    public function __construct(
        #[Param('Recording', 'Name of a recording (Record, bin/silent action-replay:record <name>)', example: 'login', choices: 'recordings')]
        public string $recording,

        #[Param('Speed', '2 plays twice as fast: every pause is halved (empty: the default speed of the settings)', min: 0.05, max: 20)]
        public ?float $speed = null,

        #[Param('Open the URL', 'Open the URL the recording started on first')]
        public bool $openUrl = true,

        #[Param('Resize', 'Resize the window so the viewport has the recorded size (coordinates are viewport pixels)')]
        public bool $resize = true,

        #[Param('Force navigation', 'When a recorded navigation did not happen in time, open its URL')]
        public bool $forceNavigation = true,

        #[Param('Navigation timeout', 'Seconds to wait for a recorded navigation (empty: the setting)', min: 0)]
        public ?float $navigationTimeout = null,

        #[Param('All moves', 'Send every recorded mouse sample even when chromedriver cannot keep up (the replay gets slower)')]
        public bool $allMoves = false,
    ) {
        if (trim($recording) === '') {
            throw new \InvalidArgumentException('recording: the name of a recording');
        }
    }

    /** @return array<string, string> the recordings there are now: name => name */
    public static function recordings(): array
    {
        $names = [];
        foreach (glob(RecordingStore::default()->dir() . '/*.json') ?: [] as $file) {
            $name = basename($file, '.json');
            $names[$name] = $name;
        }
        ksort($names, SORT_NATURAL | SORT_FLAG_CASE);

        return $names;
    }

    /** The speed and timeout given, else those of the settings */
    public function options(): ReplayOptions
    {
        $settings = ActionReplay::settings();

        return new ReplayOptions(
            speed: $this->speed ?? $settings->defaultSpeed,
            openUrl: $this->openUrl,
            resize: $this->resize,
            forceNavigation: $this->forceNavigation,
            navigationTimeout: $this->navigationTimeout ?? $settings->navigationTimeout,
            allMoves: $this->allMoves,
        );
    }
}
