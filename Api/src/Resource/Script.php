<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ActionProcessor;

/** JavaScript in the page. The same actions run through POST /sessions/{id}/steps as "script.<action>". */
#[ApiResource(
    shortName: 'Script',
    description: 'JavaScript in the page',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/script/execute',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_script_execute',
            status: 200,
            description: 'Runs script (with return) and answers its result; args are arguments[0..]',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'script.execute'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/script/async',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_script_async',
            status: 200,
            description: 'Runs script that calls its last argument with the result: const done = arguments[arguments.length - 1]',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'script.async'],
        ),
    ],
)]
final class Script
{
    #[ApiProperty(description: 'JavaScript')]
    public ?string $script = null;

    #[ApiProperty(description: 'Values passed as arguments')]
    public array $args = [];
}
