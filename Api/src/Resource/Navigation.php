<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ActionProcessor;

/** Pages of the current tab: open a url, back, forward, refresh. The same actions run through POST /sessions/{id}/steps as "navigation.<action>". */
#[ApiResource(
    shortName: 'Navigation',
    description: 'Pages of the current tab: open a url, back, forward, refresh',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/navigation/navigate',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_navigation_navigate',
            status: 200,
            description: 'Opens url in the current tab',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'navigation.navigate'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/navigation/back',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_navigation_back',
            status: 200,
            description: 'Goes back in the history',
            read: false,
            input: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'navigation.back'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/navigation/forward',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_navigation_forward',
            status: 200,
            description: 'Goes forward in the history',
            read: false,
            input: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'navigation.forward'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/navigation/refresh',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_navigation_refresh',
            status: 200,
            description: 'Reloads the page',
            read: false,
            input: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'navigation.refresh'],
        ),
    ],
)]
final class Navigation
{
    #[ApiProperty(description: 'Address to open (navigate)')]
    public ?string $url = null;
}
