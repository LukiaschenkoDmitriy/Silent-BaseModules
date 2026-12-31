<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Modules\Api\ModuleActionCatalog;
use Modules\Api\Resource\ModuleAction;
use Modules\Api\Store;
use Silent\Core\Module\ModuleStore;
use Silent\Core\ModuleAction\ActionDefinition;

/** @implements ProviderInterface<ModuleAction> */
final class ModuleActionProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $store = Store::find();
        if ($operation instanceof CollectionOperationInterface) {
            return array_map(static fn (ActionDefinition $d): ModuleAction => self::describe($d, $store), ModuleActionCatalog::all()->all());
        }

        return self::describe(ModuleActionCatalog::get((string) $uriVariables['name']), $store);
    }

    public static function describe(ActionDefinition $definition, ?ModuleStore $store = null): ModuleAction
    {
        $unavailable = ModuleActionCatalog::unavailable($definition, $store);

        return new ModuleAction(
            name: $definition->name,
            label: $definition->label,
            description: $definition->description,
            module: $definition->module,
            moduleName: substr((string) strrchr('\\' . $definition->module, '\\'), 1),
            paramsSchema: $definition->paramsSchema(),
            outputs: $definition->outputs(),
            available: $unavailable === null,
            unavailable: $unavailable,
            needsModuleOn: $definition->needsModuleOn,
            stoppable: $definition->stoppable,
            awaitable: $definition->awaitable,
        );
    }
}
