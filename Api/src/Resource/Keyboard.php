<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ActionProcessor;

/** Keys into the focused element. The same actions run through POST /sessions/{id}/steps as "keyboard.<action>". */
#[ApiResource(
    shortName: 'Keyboard',
    description: 'Keys into the focused element',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/keyboard/type',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_keyboard_type',
            status: 200,
            description: 'Types text key by key into the focused element',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'keyboard.type'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/keyboard/press',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_keyboard_press',
            status: 200,
            description: 'Presses a key or a combination: Enter, Tab, Escape, ArrowDown, F5, Control+a, Shift+Tab',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'keyboard.press'],
        ),
    ],
)]
final class Keyboard
{
    #[ApiProperty(description: 'Text to type (type)')]
    public ?string $text = null;

    #[ApiProperty(description: 'Key or combination (press)')]
    public ?string $key = null;
}
