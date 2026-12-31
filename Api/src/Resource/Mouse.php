<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ActionProcessor;

/** The mouse at a point of the viewport, in CSS pixels (screenshot pixels / devicePixelRatio). The same actions run through POST /sessions/{id}/steps as "mouse.<action>". */
#[ApiResource(
    shortName: 'Mouse',
    description: 'The mouse at a point of the viewport, in CSS pixels (screenshot pixels / devicePixelRatio)',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/mouse/click',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_mouse_click',
            status: 200,
            description: 'Clicks at x, y (button: left, middle, right; double: a double click)',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'mouse.click'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/mouse/move',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_mouse_move',
            status: 200,
            description: 'Moves the pointer to x, y (hover)',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'mouse.move'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/mouse/scroll',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_mouse_scroll',
            status: 200,
            description: 'Turns the wheel by deltaY / deltaX at x, y (default: the middle of the viewport)',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'mouse.scroll'],
        ),
    ],
)]
final class Mouse
{
    #[ApiProperty(description: 'Viewport x in CSS pixels')]
    public ?float $x = null;

    #[ApiProperty(description: 'Viewport y in CSS pixels')]
    public ?float $y = null;

    #[ApiProperty(description: 'left, middle or right (click)')]
    public string $button = 'left';

    #[ApiProperty(description: 'A double click (click)')]
    public bool $double = false;

    #[ApiProperty(description: 'Horizontal wheel delta (scroll)')]
    public ?float $deltaX = null;

    #[ApiProperty(description: 'Vertical wheel delta, positive scrolls down (scroll)')]
    public ?float $deltaY = null;
}
