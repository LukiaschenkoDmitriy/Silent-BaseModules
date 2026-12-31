<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Modules\Api\Grid;
use Modules\Api\ModuleActionCatalog;
use Modules\Api\Resource\ModuleActionRunResult;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleAction\ModuleActions;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** @implements ProcessorInterface<mixed, ModuleActionRunResult> */
final class ModuleActionStopProcessor implements ProcessorInterface
{
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ModuleActionRunResult
    {
        $actions = ModuleActionCatalog::all();
        $definition = ModuleActionCatalog::get((string) $uriVariables['name']);
        $sessionId = Grid::info((string) $uriVariables['sessionId'])->id();
        if (!$definition->stoppable) {
            throw new ConflictHttpException("$definition->name cannot be stopped");
        }
        if (!($definition->status($sessionId)?->isRunning() ?? false)) {
            throw new ConflictHttpException("$definition->name does not run in this session");
        }

        try {
            $result = $actions->stop($definition, $sessionId, new ActionContext($sessionId));
        } catch (ActionFailedException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return new ModuleActionRunResult($definition->name, $result->result, $result->logs, null, null, $result->durationMs);
    }
}
