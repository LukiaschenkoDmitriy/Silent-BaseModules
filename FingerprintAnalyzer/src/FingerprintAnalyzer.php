<?php declare(strict_types=1);

namespace Modules\FingerprintAnalyzer;

use Silent\Core\Module\Module;

/**
 * The analysis is a console command now: bin/silent fingerprint:analyze (Command\FingerprintAnalyzeCommand).
 *
 * It needs a session without the sync, while FingerprintSync must be in the session from its creation,
 * so the two cannot share the session of a Setup. The command runs in a session of its own:
 * run it once per Chrome version and keep only FingerprintSync in Setup::modules().
 *
 * Installed, never turned on (module:on refuses it): it does nothing when a session starts.
 */
class FingerprintAnalyzer extends Module
{
    public static function getDescription(): string
    {
        return 'Command fingerprint:analyze: compares WebDriver Chrome with the real one and writes the sync config';
    }
}
