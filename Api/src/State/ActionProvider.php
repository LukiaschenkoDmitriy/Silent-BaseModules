<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Modules\Api\Action\ActionDefinition;
use Modules\Api\Action\Actions;
use Modules\Api\Resource\Action;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @implements ProviderInterface<Action> */
final class ActionProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        if ($operation instanceof CollectionOperationInterface) {
            return array_values(array_map(self::describe(...), Actions::catalog()));
        }

        $definition = Actions::catalog()[(string) $uriVariables['name']] ?? throw new NotFoundHttpException("No action {$uriVariables['name']}");

        return self::describe($definition);
    }

    private static function describe(ActionDefinition $definition): Action
    {
        return new Action(
            name: $definition->name,
            category: $definition->category(),
            label: $definition->label,
            description: $definition->description,
            fields: $definition->fields,
            returns: $definition->returns,
            outputs: array_map(static fn ($o): array => $o->toArray(), $definition->outputs),
        );
    }
}
