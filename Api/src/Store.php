<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Core\Database\Database;
use Silent\Core\Module\ModuleStore;
use Symfony\Component\HttpKernel\Exception\ServiceUnavailableHttpException;

/** The module database of the project (SILENT_DATABASE_URL) */
final class Store
{
    public static function get(): ModuleStore
    {
        return self::find($error) ?? throw new ServiceUnavailableHttpException(null, "Module database unavailable: $error");
    }

    /** Null when there is no database, or it does not answer */
    public static function find(?string &$error = null): ?ModuleStore
    {
        if (!Database::reachable($error)) {
            return null;
        }
        try {
            $store = ModuleStore::forProject();
            $store->installed();

            return $store;
        } catch (\Throwable $e) {
            $error = 'no module tables (bin/silent db:migrate): ' . $e->getMessage();

            return null;
        }
    }
}
