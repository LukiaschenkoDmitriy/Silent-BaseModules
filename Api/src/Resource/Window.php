<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ActionProcessor;

/** Tabs and windows of the session. The same actions run through POST /sessions/{id}/steps as "window.<action>". */
#[ApiResource(
    shortName: 'Window',
    description: 'Tabs and windows of the session',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/window/list',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_window_list',
            status: 200,
            description: 'The current window and every handle',
            read: false,
            input: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'window.list'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/window/switch',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_window_switch',
            status: 200,
            description: 'Switches to the window handle',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'window.switch'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/window/open',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_window_open',
            status: 200,
            description: 'Opens a new tab (type: tab or window), switches to it, opens url when given: its handle',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'window.open'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/window/close',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_window_close',
            status: 200,
            description: 'Closes the current window and switches to the first one left: the handles left',
            read: false,
            input: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'window.close'],
        ),
    ],
)]
final class Window
{
    #[ApiProperty(description: 'Window handle (switch)')]
    public ?string $handle = null;

    #[ApiProperty(description: 'tab or window (open)')]
    public string $type = 'tab';

    #[ApiProperty(description: 'Address to open in the new tab (open)')]
    public ?string $url = null;
}
