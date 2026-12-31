<?php declare(strict_types=1);

namespace Modules\ActionReplay\Collection;

use Modules\ActionReplay\RecordingStore;
use Silent\Core\Module\Params\Param;

/** A new name for a recording (Rename, Duplicate) */
final class NameParams
{
    public function __construct(
        #[Param('Name', 'Letters, digits, "-", "_" or "."', example: 'login-2')]
        public string $name,

        #[Param('Overwrite', 'Replace a recording of that name')]
        public bool $overwrite = false,
    ) {
        RecordingStore::checkName($name);
    }
}
