<?php declare(strict_types=1);

namespace Modules\ActionReplay\Collection;

use Silent\Core\Env\Env;
use Silent\Core\Module\Params\Param;
use Silent\Core\WebDriver\WebDriver;

/** Where and how Replay in session plays a recording */
final class ReplayInSessionParams
{
    public function __construct(
        #[Param('Session', 'An open session of the grid', choices: 'sessions')]
        public string $session,

        #[Param('Speed', '2 plays twice as fast (empty: the default speed of the settings)', min: 0.05, max: 20)]
        public ?float $speed = null,

        #[Param('Open the URL', 'Open the URL the recording started on first')]
        public bool $openUrl = true,
    ) {
        if (trim($session) === '') {
            throw new \InvalidArgumentException('session: an open session');
        }
    }

    /** @return array<string, string> the open sessions of the grid: id => a label */
    public static function sessions(): array
    {
        try {
            $sessions = WebDriver::connect(Env::get(Env::HUB, 'http://localhost:4444'))->sessions();
        } catch (\Throwable) {
            return [];
        }
        $choices = [];
        foreach ($sessions as $info) {
            $owner = $info->owner !== null ? substr((string) strrchr('\\' . $info->owner, '\\'), 1) : null;
            $choices[$info->id()] = implode(' · ', array_filter([substr($info->id(), 0, 8), $info->browserName(), $owner, $info->start?->format('H:i')]));
        }

        return $choices;
    }
}
