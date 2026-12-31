<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Console\Support\SetupFinder;
use Silent\Core\DI\ContainerLoader;
use Silent\Core\Module\BaseModule;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Project;

/**
 * Whether a module works here. Composer loads the classes of every module of modules/, for everyone:
 * what a module does is asked by the Setups of the space instead (Project::space()), so one that is
 * on in no Setup of a user does nothing for them.
 */
final class ModuleAccess
{
    /** In a session of $setup (Setups::resolve()) */
    public static function on(string $module, string $setup, ModuleStore $store): bool
    {
        if (BaseModule::is($module)) {
            return true;
        }
        if (!self::there($module, $store)) {
            return false;
        }

        return $store->setupModule($setup, $module)?->enabled
            ?? (in_array($module, Setups::codeModules()[$setup] ?? [], true) || self::byDefault($module, $store));
    }

    /** In any Setup: its actions are offered, its collections and pages are there */
    public static function usable(string $module, ModuleStore $store): bool
    {
        if (BaseModule::is($module)) {
            return true;
        }
        $setups = Setups::all();

        return $setups === []
            ? self::there($module, $store) && self::byDefault($module, $store)
            : array_any($setups, static fn (string $setup): bool => self::on($module, $setup, $store));
    }

    /** Installed, or in modules/ where every module is there for all */
    public static function there(string $module, ModuleStore $store): bool
    {
        return $store->findInstalled($module) !== null || ContainerLoader::isLocal($module, Project::dir());
    }

    /** The project itself (its owner, bin/silent): an installed module works until it is turned off. A space turns on what it wants */
    private static function byDefault(string $module, ModuleStore $store): bool
    {
        return Project::space() === null && $store->findInstalled($module) !== null;
    }
}
