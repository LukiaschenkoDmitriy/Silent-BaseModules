<?php declare(strict_types=1);

namespace Modules\Api\Resource;

/** POST /sessions */
final class SessionInput
{
    /** Setup class or short name; default: the only Setup of the project */
    public ?string $setup = null;
    /** new: always a new session; reuse: the one of the Setup while open, else new; replace: close it, then new */
    public string $mode = 'new';
    /**
     * Capabilities on top of the Setup's and its modules' (they win), for a session created now; a session
     * reused keeps its own. Keys: args, prefs, excludeSwitches, enableFeatures, disableFeatures, chrome,
     * pageLoadStrategy, acceptInsecureCerts, unhandledPromptBehavior, timeouts, proxy, browserVersion, vendor
     *
     * @var array<string, mixed>
     */
    public array $capabilities = [];
}
