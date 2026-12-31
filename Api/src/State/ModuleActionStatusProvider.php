<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Modules\Api\Grid;
use Modules\Api\ModuleActionCatalog;
use Symfony\Component\HttpFoundation\JsonResponse;

/** @implements ProviderInterface<JsonResponse> */
final class ModuleActionStatusProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): JsonResponse
    {
        $definition = ModuleActionCatalog::get((string) $uriVariables['name']);
        $sessionId = Grid::info((string) $uriVariables['sessionId'])->id();
        $status = $definition->status($sessionId);

        return new JsonResponse(['action' => $definition->name] + ($status?->toArray() ?? ['state' => 'none']));
    }
}
