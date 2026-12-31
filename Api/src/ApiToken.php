<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Core\Env\Env;
use Silent\Core\Project;

/** The token every API request carries: SILENT_API_TOKEN, else <project>/var/api/token */
final class ApiToken
{
    public const ENV = 'SILENT_API_TOKEN';

    public static function get(): ?string
    {
        $token = Env::get(self::ENV);
        if ($token === null && is_file(self::file())) {
            $token = trim((string) file_get_contents(self::file()));
        }

        return $token !== null && $token !== '' ? $token : null;
    }

    /** The token, created into var/api/token (mode 0600) when there is none */
    public static function ensure(): string
    {
        $token = self::get();
        if ($token !== null) {
            return $token;
        }

        $token = bin2hex(random_bytes(24));
        Project::sharedDir('api', create: true);
        $file = self::file();
        if (file_put_contents($file, $token . "\n") === false) {
            throw new \RuntimeException("Unable to write $file");
        }
        chmod($file, 0600);

        return $token;
    }

    public static function file(): string
    {
        return Project::sharedDir('api') . '/token';
    }

    public static function matches(?string $given): bool
    {
        $token = self::get();

        return $token !== null && $given !== null && hash_equals($token, $given);
    }
}
