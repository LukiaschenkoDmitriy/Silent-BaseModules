<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\ActionProcessor;

/**
 * Any action by its name, "category.action", with the fields of its category: what the category
 * endpoints do, through one endpoint (a site can send a list of steps one by one).
 *
 *   navigation.navigate url | navigation.back | navigation.forward | navigation.refresh
 *   element.find | element.click | element.clear | element.text   selector [using]
 *   element.type selector text [using] | element.attribute selector name [using]
 *   mouse.click x y [button] [double] | mouse.move x y | mouse.scroll deltaY|deltaX [x y]
 *   keyboard.type text | keyboard.press key
 *   script.execute script [args] | script.async script [args]
 *   window.list | window.switch handle | window.open [type] [url] | window.close
 *   wait ms
 */
#[ApiResource(
    shortName: 'Step',
    description: 'Any action by its name (category.action), with the fields of its category',
    operations: [
        new Post(
            uriTemplate: '/sessions/{sessionId}/steps',
            uriVariables: ['sessionId' => new Link(fromClass: Session::class)],
            status: 200,
            description: 'Runs any action: navigation.*, element.*, mouse.*, keyboard.*, script.*, window.*, wait',
            read: false,
            output: StepResult::class,
            processor: ActionProcessor::class,
        ),
    ],
)]
final class Step
{
    #[ApiProperty(description: 'category.action, e.g. navigation.navigate, element.click, mouse.click, keyboard.press, wait', example: 'navigation.navigate')]
    public string $action = '';

    #[ApiProperty(description: 'navigation.navigate, window.open')]
    public ?string $url = null;
    #[ApiProperty(description: 'element.*')]
    public ?string $selector = null;
    #[ApiProperty(description: 'element.*: css, xpath, text, partial, tag')]
    public string $using = 'css';
    #[ApiProperty(description: 'element.type, keyboard.type')]
    public ?string $text = null;
    #[ApiProperty(description: 'element.attribute')]
    public ?string $name = null;
    #[ApiProperty(description: 'mouse.*: viewport x in CSS pixels')]
    public ?float $x = null;
    #[ApiProperty(description: 'mouse.*: viewport y in CSS pixels')]
    public ?float $y = null;
    #[ApiProperty(description: 'mouse.click: left, middle, right')]
    public string $button = 'left';
    #[ApiProperty(description: 'mouse.click')]
    public bool $double = false;
    #[ApiProperty(description: 'mouse.scroll')]
    public ?float $deltaX = null;
    #[ApiProperty(description: 'mouse.scroll')]
    public ?float $deltaY = null;
    #[ApiProperty(description: 'keyboard.press: Enter, Tab, Control+a, ...')]
    public ?string $key = null;
    #[ApiProperty(description: 'script.*')]
    public ?string $script = null;
    #[ApiProperty(description: 'script.*')]
    public array $args = [];
    #[ApiProperty(description: 'window.switch')]
    public ?string $handle = null;
    #[ApiProperty(description: 'window.open: tab or window')]
    public string $type = 'tab';
    #[ApiProperty(description: 'wait: milliseconds, up to 10000')]
    public ?int $ms = null;
    #[ApiProperty(description: 'module.stop: the stoppable module action to stop (GET /module-actions)')]
    public ?string $moduleAction = null;
    #[ApiProperty(description: 'module.stop: pass when it does not run (default true)')]
    public ?bool $missingOk = null;
    #[ApiProperty(description: 'element.*: an element found before to search in: its ref (element.find gives one with each element); before within')]
    public ?string $withinElement = null;
    #[ApiProperty(description: 'element.*: a CSS selector of the element to search in (a card, a row); empty: the whole page')]
    public ?string $within = null;
    #[ApiProperty(description: 'element.*: which element "within" matches: 1 the first (default), -1 the last')]
    public ?int $withinIndex = null;
    #[ApiProperty(description: 'element.findOne: which match, 1 the first (default), -1 the last')]
    public ?int $index = null;
    #[ApiProperty(description: 'element.attribute, element.attributes, element.find: attribute (as written, default) or property (as it is now: the full URL of href)')]
    public string $read = 'attribute';
    #[ApiProperty(description: 'element.find: the attributes that come with each element')]
    public array $attributes = [];
}
