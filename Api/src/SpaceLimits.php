<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Core\DTO\Capabilities\CapabilitiesPatch;
use Silent\Core\Project;

/**
 * What a user in a space may not ask of a browser: it runs on the computer of the owner. A switch that
 * starts a program, reads or writes a path there or opens its debugging, a file of its disk.
 * The project itself (no space) may all.
 */
final class SpaceLimits
{
    private const ARGS = '/cmd-prefix|launcher|subprocess|debugging|extension|sandbox|web-security|(^|-)(dir|directory|path|file|binary|socket)(-|$)|user-data|profile|^log|logging|dump|^app|startup|native-messaging|nacl|ppapi|plugin/';

    /** Where files go */
    private const PREFS = '/^(download|savefile|printing|selectfile|extensions)\b/';

    /** Paths in goog:chromeOptions */
    private const CHROME = ['minidumpPath', 'logPath', 'localState', 'windowTypes', 'androidPackage', 'androidExecName', 'androidDeviceSocket'];

    /** @throws \InvalidArgumentException it names what is not taken */
    public static function capabilities(CapabilitiesPatch $patch): void
    {
        if (Project::space() === null) {
            return;
        }
        foreach ($patch->args as $arg) {
            $name = strtolower(ltrim(strtok($arg, '=') ?: '', '- '));
            if (preg_match(self::ARGS, $name)) {
                throw new \InvalidArgumentException("capabilities.args: --$name reaches the computer of the API: only its owner may use it");
            }
        }
        foreach (array_keys($patch->prefs) as $pref) {
            if (preg_match(self::PREFS, strtolower((string) $pref))) {
                throw new \InvalidArgumentException("capabilities.prefs: only the owner of the API may set $pref");
            }
        }
        if ($own = array_intersect(array_keys($patch->chrome), self::CHROME)) {
            throw new \InvalidArgumentException('capabilities.chrome: only the owner of the API may set ' . implode(', ', $own));
        }
        foreach (array_keys($patch->vendor) as $name) {
            // the whole of the Chrome options would come in by it
            if (!str_starts_with(strtolower((string) $name), 'se:') || strtolower((string) $name) === 'se:cdp') {
                throw new \InvalidArgumentException("capabilities.vendor: only the owner of the API may set $name");
            }
        }
    }

    /** @throws \InvalidArgumentException */
    public static function url(string $url): void
    {
        if (Project::space() !== null && !preg_match('#^\s*(https?:|about:blank\s*$|data:)#i', $url)) {
            throw new \InvalidArgumentException('url: only http, https, data and about:blank');
        }
    }
}
