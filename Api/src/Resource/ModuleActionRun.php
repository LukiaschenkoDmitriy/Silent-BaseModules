<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ModuleActionRunProcessor;
use Modules\Api\State\ModuleActionStopProcessor;
use Modules\Api\State\ModuleActionStatusProvider;
use ApiPlatform\Metadata\Get;

/**
 * Runs an action on an open session: {"params": {...}}. Params that do not fit: 422 with a
 * violation by param (params.<path>), before it runs. It failed: 422, its message.
 */
#[ApiResource(
    shortName: 'ModuleActionRun',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/module-actions/{name}',
            uriVariables: [
                'sessionId' => new Link(fromClass: Session::class),
                'name' => new Link(fromClass: ModuleAction::class),
            ],
            requirements: ['name' => '[A-Za-z0-9][A-Za-z0-9._-]*'],
            status: 200,
            description: 'Runs an action (GET /module-actions) on the session',
            read: false,
            output: ModuleActionRunResult::class,
            processor: ModuleActionRunProcessor::class,
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/module-actions/{name}/stop',
            uriVariables: [
                'sessionId' => new Link(fromClass: Session::class),
                'name' => new Link(fromClass: ModuleAction::class),
            ],
            requirements: ['name' => '[A-Za-z0-9][A-Za-z0-9._-]*'],
            status: 200,
            description: 'Stops a stoppable action (stoppable in GET /module-actions) that runs in the session; its result is that of the stop. Not stoppable or not running there: 409',
            read: false,
            deserialize: false,
            output: ModuleActionRunResult::class,
            processor: ModuleActionStopProcessor::class,
        ),
        new Get(
            uriTemplate: '/sessions/{sessionId}/module-actions/{name}/status',
            uriVariables: [
                'sessionId' => new Link(fromClass: Session::class),
                'name' => new Link(fromClass: ModuleAction::class),
            ],
            requirements: ['name' => '[A-Za-z0-9][A-Za-z0-9._-]*'],
            description: 'What a stoppable action does in the session: {state: running|finished|failed, since, endedAt, info, result, error}; state none when it never ran there',
            output: false,
            provider: ModuleActionStatusProvider::class,
        ),
    ],
)]
final class ModuleActionRun
{
    #[ApiProperty(description: 'Its params (paramsSchema of GET /module-actions/{name})', example: ['recording' => 'login'])]
    public ?array $params = null;

    #[ApiProperty(description: 'An awaitable action (a replay): wait for its end and answer with its result (default); false: answer once it started, its end in GET /sessions/{id}/module-actions/{name}/status')]
    public bool $wait = true;
}
