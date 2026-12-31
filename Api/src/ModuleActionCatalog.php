<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\Module\ModuleStore;
use Silent\Core\WebDriver\Connection\SessionInfo;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Silent\Core\ModuleAction\ActionDefinition;
use Silent\Core\ModuleAction\ModuleActions;
use Silent\Core\Project;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** The actions of the modules of the project (Module::actions()) */
final class ModuleActionCatalog
{
    public static function all(): ModuleActions
    {
        $modules = [];
        foreach ((new ModuleFinder(Project::dir()))->find() as $module) {
            if ($module->error === null) {
                $modules[] = $module->class;
            }
        }

        return ModuleActions::of($modules);
    }

    /**
     * Why it cannot run now (its module is on in no Setup), null when it can. Without the module
     * database nothing is known: it is not held back.
     */
    public static function unavailable(ActionDefinition $definition, ?ModuleStore $store): ?string
    {
        if ($store === null || ModuleAccess::usable($definition->module, $store)) {
            return null;
        }
        $short = Setups::short($definition->module);

        return ModuleAccess::there($definition->module, $store) ? "$short is on in no Setup" : "$short is not installed: bin/silent module:install $short";
    }

    /**
     * Throws when it cannot run on this session: its module is not on in the Setup of the session. One that
     * builds on what the module does as a session starts (AsAction::$needsModuleOn) needs it turned on there
     */
    public static function assertRunsOn(ActionDefinition $definition, SessionInfo $session): void
    {
        $store = Store::find();
        if (($reason = self::unavailable($definition, $store)) !== null) {
            throw new ConflictHttpException($reason);
        }
        $short = Setups::short($definition->module);
        $setup = $session->owner;
        // the owner of the project works on sessions of other programs too
        if (!$definition->needsModuleOn && Project::space() === null && ($setup === null || !in_array($setup, Setups::all(), true))) {
            return;
        }
        if ($setup === null) {
            throw new ConflictHttpException("$definition->name needs $short on in the Setup of the session; no Setup of this project created this one");
        }
        $enabled = match (true) {
            // it builds on what the module did as the session started: on by itself is not enough
            $definition->needsModuleOn => $store?->setupModule($setup, $definition->module)?->enabled
                ?? in_array($definition->module, Setups::codeModules()[$setup] ?? [], true),
            default => $store === null || ModuleAccess::on($definition->module, $setup, $store),
        };
        if (!$enabled) {
            throw new ConflictHttpException(sprintf('%s needs %s on in %s, the Setup of the session: turn it on there and start a new session', $definition->name, $short, Setups::short($setup)));
        }
    }

    public static function get(string $name): ActionDefinition
    {
        return self::all()->find($name) ?? throw new NotFoundHttpException("No action $name (GET /api/module-actions)");
    }
}
