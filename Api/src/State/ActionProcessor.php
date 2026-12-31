<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Modules\Api\Action\ActionRunner;
use Modules\Api\Action\Params;
use Modules\Api\Resource\Step;
use Modules\Api\Resource\StepResult;

/**
 * Category endpoints (the action in the operation, extraProperties.action) and /steps (the action
 * in the body) run the same actions.
 *
 * @implements ProcessorInterface<object|null, StepResult>
 */
final class ActionProcessor implements ProcessorInterface
{
    public function __construct(private readonly ActionRunner $runner) {}

    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): StepResult
    {
        $data = is_object($data) ? $data : null;
        $action = $operation->getExtraProperties()['action'] ?? ($data instanceof Step ? $data->action : '');

        return $this->runner->run((string) $uriVariables['sessionId'], $action, Params::of($data));
    }
}
