<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ActionProcessor;

/** Elements of the page, found by a selector (using: css by default, xpath, text, partial, tag). The same actions run through POST /sessions/{id}/steps as "element.<action>". */
#[ApiResource(
    shortName: 'Element',
    description: 'Elements of the page, found by a selector (using: css by default, xpath, text, partial, tag)',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/find',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_find',
            status: 200,
            description: 'The matching elements (up to 50): tag, text, rect, visible',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.find'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/find-one',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_find_one',
            status: 200,
            description: 'One matching element (index: 1 the first, -1 the last): ref, tag, text, rect, visible, attributes',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.findOne'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/click',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_click',
            status: 200,
            description: 'Clicks the first matching element',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.click'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/type',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_type',
            status: 200,
            description: 'Types text into the element (appended to its value)',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.type'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/clear',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_clear',
            status: 200,
            description: 'Empties an input or textarea',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.clear'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/text',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_text',
            status: 200,
            description: 'The visible text of the element',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.text'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/attribute',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_attribute',
            status: 200,
            description: 'An attribute of the element (name)',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.attribute'],
        ),
        new Post(
            uriTemplate: '/sessions/{sessionId}/element/attributes',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            name: 'action_element_attributes',
            status: 200,
            description: 'An attribute (name) of every matching element (up to 50)',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
            extraProperties: ['action' => 'element.attributes'],
        ),
    ],
)]
final class Element
{
    #[ApiProperty(description: 'Selector of the element')]
    public ?string $selector = null;

    #[ApiProperty(description: 'css, xpath, text (link text), partial (part of a link text), tag')]
    public string $using = 'css';

    #[ApiProperty(description: 'Text to type (type)')]
    public ?string $text = null;

    #[ApiProperty(description: 'Attribute name (attribute, attributes)')]
    public ?string $name = null;

    #[ApiProperty(description: 'An element found before to search in: its ref (element.find gives one with each element); before within')]
    public ?string $withinElement = null;

    #[ApiProperty(description: 'A CSS selector of the element to search in (a card, a row); empty: the whole page')]
    public ?string $within = null;

    #[ApiProperty(description: 'Which element "within" matches: 1 the first (default), -1 the last')]
    public ?int $withinIndex = null;

    #[ApiProperty(description: 'findOne: which match, 1 the first (default), -1 the last')]
    public ?int $index = null;

    #[ApiProperty(description: 'attribute (as written, default) or property (as it is now: the full URL of href)')]
    public string $read = 'attribute';

    #[ApiProperty(description: 'find: the attributes that come with each element')]
    public array $attributes = [];
}
