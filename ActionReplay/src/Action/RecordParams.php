<?php declare(strict_types=1);

namespace Modules\ActionReplay\Action;

use Silent\Core\Module\Params\Param;

/** What Record records */
final class RecordParams
{
    public function __construct(
        #[Param('Name', 'The recording is saved as var/action-replay/<name>.json', example: 'login')]
        public string $name,

        #[Param('Open URL', 'Open this URL when the recording starts (empty: stay on the current page)', example: 'https://example.com')]
        public ?string $url = null,

        #[Param('Max seconds', 'Stop by itself after this many seconds (empty: the setting Max recording seconds, else until Stop)', min: 1)]
        public ?float $maxSeconds = null,

        #[Param('Overwrite', 'Replace a recording of the same name')]
        public bool $overwrite = false,
    ) {
        if (!preg_match('/^[\w.-]+$/', $name)) {
            throw new \InvalidArgumentException('name: letters, digits, "-", "_" or "."');
        }
    }
}
