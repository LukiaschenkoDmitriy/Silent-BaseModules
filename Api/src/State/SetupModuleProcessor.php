<?php declare(strict_types=1);

namespace Modules\Api\State;

use Modules\Api\ModuleAccess;
use Modules\Api\ModuleParams;
use Silent\Core\Module\BaseModule;
use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Modules\Api\Resource\SetupModule;
use Modules\Api\Setups;
use Modules\Api\Store;
use Silent\Console\Module\ModuleFinder;
use Silent\Core\Module\ModuleStore;
use Silent\Core\Project;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * module:on / module:off / back to the code, as bin/silent does: only an installed module turns on.
 *
 * @implements ProcessorInterface<SetupModule, SetupModule|null>
 */
final class SetupModuleProcessor implements ProcessorInterface
{
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?SetupModule
    {
        \assert($data instanceof SetupModule);
        $setup = Setups::resolve((string) $uriVariables['setup']);
        $module = (string) (new ModuleFinder(Project::dir()))->resolve((string) $uriVariables['module'])?->class;
        $store = Store::get();

        if ($operation instanceof DeleteOperationInterface || $data->enabled === null) {
            $store->reset($setup, $module);

            return $operation instanceof DeleteOperationInterface ? null : SetupModuleProvider::load($setup, $module);
        }

        if ($data->enabled && !ModuleAccess::there($module, $store)) {
            throw new ConflictHttpException(sprintf('%s is not installed: bin/silent module:install %s', Setups::short($module), Setups::short($module)));
        }
        if (BaseModule::is($module)) {
            throw new ConflictHttpException(sprintf('%s is a part of the project: always on', Setups::short($module)));
        }
        $store->turn($setup, $module, $data->enabled, $data->params !== null ? ModuleParams::check($module, $data->params) : ModuleStore::KEEP);

        return SetupModuleProvider::load($setup, $module);
    }
}
