<?php declare(strict_types=1);

namespace Modules\Api\Action;

use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\Command\W3C\Actions\PerformActionsCommand;
use Silent\Core\Command\W3C\Actions\ReleaseActionsCommand;
use Silent\Core\Command\W3C\Document\ExecuteAsyncScriptCommand;
use Silent\Core\Command\W3C\Document\ExecuteScriptCommand;
use Silent\Core\Command\W3C\Element\Action\ElementChangeValueCommand;
use Silent\Core\Command\W3C\Element\Action\ElementClearCommand;
use Silent\Core\Command\W3C\Element\Action\ElementClickCommand;
use Silent\Core\Command\W3C\Element\Find\FindElementCommand;
use Silent\Core\Command\W3C\Element\Find\FindElementsCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindElementInCommand;
use Silent\Core\Command\W3C\Element\Find\In\FindElementsInCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementAttributeCommand;
use Silent\Core\Command\W3C\Element\Get\GetElementTextCommand;
use Silent\Core\Command\W3C\Navigation\NavigateBackCommand;
use Silent\Core\Command\W3C\Navigation\NavigateForwardCommand;
use Silent\Core\Command\W3C\Navigation\NavigateToCommand;
use Silent\Core\Command\W3C\Navigation\RefreshPageCommand;
use Silent\Core\Command\W3C\Window\CloseCurrentWindowCommand;
use Silent\Core\Command\W3C\Window\CreateWindowCommand;
use Silent\Core\Command\W3C\Window\GetCurrentWindowCommand;
use Silent\Core\Command\W3C\Window\GetWindowHandlesCommand;
use Silent\Core\Command\W3C\Window\SwitchToWindowCommand;
use Silent\Core\DTO\Element\FindConstants;
use Silent\Core\DTO\Element\FindStrategy;
use Silent\Core\DTO\Window\WindowType;
use Silent\Core\WebDriver\WebDriver;
use Modules\Api\ModuleActionCatalog;
use Modules\Api\SpaceLimits;
use Silent\Core\Project;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Every action a session can run, by "category.action": the category endpoints
 * (/sessions/{id}/navigation/back, ...) and the generic /sessions/{id}/steps run the same code.
 * catalog() describes them with their fields: GET /actions answers it, a client builds its forms from it.
 */
final class Actions
{
    /** using => what it finds by */
    public const STRATEGIES = [
        'css' => FindStrategy::CSS_SELECTOR,
        'xpath' => FindStrategy::XPATH,
        'text' => FindStrategy::TEXT,
        'partial' => FindStrategy::PARTIAL_TEXT,
        'tag' => FindStrategy::TAG,
    ];

    /** @var ?array<string, ActionDefinition> */
    private static ?array $catalog = null;

    /**
     * Every action, by name, in the order a client lists them: what GET /actions answers
     *
     * @return array<string, ActionDefinition>
     */
    public static function catalog(): array
    {
        if (self::$catalog !== null) {
            return self::$catalog;
        }

        $selector = new ActionField('selector', ActionField::STRING, 'Selector', true, 'What finds the element, read as using says. With Inside element: . is that element itself', '#login, //button, Sign in');
        $using = new ActionField('using', ActionField::ENUM, 'Find by', options: [
            'css' => 'CSS', 'xpath' => 'XPath', 'text' => 'Link text', 'partial' => 'Partial link text', 'tag' => 'Tag',
        ], default: 'css');
        // the element to search in: a card, a row of a table (For each: its Number to Inside number)
        $within = new ActionField('within', ActionField::STRING, 'Inside', description: 'A CSS selector of the element to search in (a card, a row); empty: the whole page. Selector is then read inside it (XPath: start it with .//)', example: '.offer-card');
        $withinIndex = new ActionField('withinIndex', ActionField::INTEGER, 'Inside number', description: 'Which element Inside matches: 1 the first, -1 the last (For each: its Number)', default: 1);
        // an element found before (Find elements gives each its ref): a card of the For each, searched in as it is
        $withinElement = new ActionField('withinElement', ActionField::STRING, 'Inside element', description: 'An element found before, to search in: its ref (Find elements gives one with each element; For each over them: {{ item.ref }}). Before Inside', example: '{{ item.ref }}');
        $read = new ActionField('read', ActionField::ENUM, 'Read', options: [
            'attribute' => 'Attribute, as written in the page',
            'property' => 'Property, as it is now (href: the full URL, value: what is typed)',
        ], default: 'attribute');
        $x = new ActionField('x', ActionField::NUMBER, 'X', true, 'Viewport x in CSS pixels (screenshot pixels / devicePixelRatio)', min: 0);
        $y = new ActionField('y', ActionField::NUMBER, 'Y', true, 'Viewport y in CSS pixels (screenshot pixels / devicePixelRatio)', min: 0);
        $script = new ActionField('script', ActionField::TEXT, 'Script', true, 'The body of a function: return gives the result', 'return document.title');
        $args = new ActionField('args', ActionField::LIST, 'Arguments', description: 'A JSON list: arguments[0], arguments[1], ...', example: '[1, "two"]', default: []);

        $definitions = [
            new ActionDefinition('navigation.navigate', 'navigate', 'Go to URL', 'Opens a URL in the current window and waits for it to load',
                [new ActionField('url', ActionField::URL, 'URL', true, example: 'https://example.com')]),
            new ActionDefinition('navigation.back', 'back', 'Back', 'Goes back in the history of the window'),
            new ActionDefinition('navigation.forward', 'forward', 'Forward', 'Goes forward in the history of the window'),
            new ActionDefinition('navigation.refresh', 'refresh', 'Refresh', 'Reloads the page'),

            new ActionDefinition('element.find', 'find', 'Find elements', 'Finds the elements a selector matches (in the page, or inside an element), up to ' . self::MAX_FOUND,
                [$selector, $using, new ActionField('attributes', ActionField::LIST, 'Attributes', description: 'Their values come with each element, in attributes: {href: …}', example: '["href", "data-id"]', default: []), $read, $withinElement, $within, $withinIndex],
                'list of {ref, tag, text, rect, visible, attributes}', [
                    new ActionOutput('elements', ActionOutput::LIST, 'Elements', '', 'Each {ref, tag, text, rect, visible, attributes}: ref is what Inside element of a later step takes', ActionOutput::OBJECT),
                ]),
            new ActionDefinition('element.findOne', 'findOne', 'Find element', 'Finds one element (in the page, or inside an element): the first the selector matches, or the one Number picks; it fails when there is none',
                [$selector, $using, new ActionField('index', ActionField::INTEGER, 'Number', description: 'Which match: 1 the first, -1 the last', default: 1),
                    new ActionField('attributes', ActionField::LIST, 'Attributes', description: 'Their values come with the element, in attributes: {href: …}', example: '["href", "data-id"]', default: []), $read, $withinElement, $within, $withinIndex],
                '{ref, tag, text, rect, visible, attributes}', [
                    new ActionOutput('element', ActionOutput::OBJECT, 'Element', '', '{ref, tag, text, rect, visible, attributes}'),
                    new ActionOutput('ref', ActionOutput::STRING, 'Ref', 'ref', 'What Inside element of a later step takes'),
                    new ActionOutput('text', ActionOutput::STRING, 'Text', 'text', 'Its visible text (200 characters at most)'),
                    new ActionOutput('attributes', ActionOutput::OBJECT, 'Attributes', 'attributes', 'The attributes asked for: {href: …}'),
                ]),
            new ActionDefinition('element.click', 'clickElement', 'Click element', 'Clicks the first element the selector matches', [$selector, $using, $withinElement, $within, $withinIndex]),
            new ActionDefinition('element.type', 'typeInto', 'Type into element', 'Types text into the first element the selector matches',
                [$selector, new ActionField('text', ActionField::STRING, 'Text', true), $using, $withinElement, $within, $withinIndex]),
            new ActionDefinition('element.clear', 'clear', 'Clear element', 'Empties an input or a textarea', [$selector, $using, $withinElement, $within, $withinIndex]),
            new ActionDefinition('element.text', 'text', 'Text of element', 'The visible text of the element', [$selector, $using, $withinElement, $within, $withinIndex], 'string',
                [new ActionOutput('text', ActionOutput::STRING, 'Text')]),
            new ActionDefinition('element.attribute', 'attribute', 'Attribute of element', 'An attribute of the first element the selector matches',
                [$selector, new ActionField('name', ActionField::STRING, 'Attribute', true, example: 'href'), $using, $read, $withinElement, $within, $withinIndex], 'string or null',
                [new ActionOutput('value', ActionOutput::STRING, 'Value', '', 'Null without the attribute')]),
            new ActionDefinition('element.attributes', 'attributes', 'Attribute of elements', 'An attribute of every element the selector matches (in the page, or inside an element), up to ' . self::MAX_FOUND,
                [$selector, new ActionField('name', ActionField::STRING, 'Attribute', true, example: 'href'), $using, $read, $withinElement, $within, $withinIndex], 'list of string or null',
                [new ActionOutput('values', ActionOutput::LIST, 'Values', '', 'In the order of the page; null where an element has no such attribute', ActionOutput::STRING)]),

            new ActionDefinition('mouse.click', 'clickAt', 'Click at point', 'Clicks at a point of the viewport', [
                $x, $y,
                new ActionField('button', ActionField::ENUM, 'Button', options: ['left' => 'Left', 'middle' => 'Middle', 'right' => 'Right'], default: 'left'),
                new ActionField('double', ActionField::BOOLEAN, 'Double click', default: false),
            ]),
            new ActionDefinition('mouse.move', 'move', 'Move mouse', 'Moves the pointer to a point of the viewport (hover)', [$x, $y]),
            new ActionDefinition('mouse.scroll', 'scroll', 'Scroll', 'Turns the wheel by deltaY and/or deltaX (at least one) at x, y', [
                new ActionField('deltaY', ActionField::NUMBER, 'Delta Y', description: 'Positive scrolls down', example: '500'),
                new ActionField('deltaX', ActionField::NUMBER, 'Delta X', description: 'Positive scrolls right'),
                new ActionField('x', ActionField::NUMBER, 'X', description: 'Default: the middle of the viewport', min: 0),
                new ActionField('y', ActionField::NUMBER, 'Y', description: 'Default: the middle of the viewport', min: 0),
            ]),

            new ActionDefinition('keyboard.type', 'typeKeys', 'Type text', 'Types text key by key into what has focus',
                [new ActionField('text', ActionField::STRING, 'Text', true)]),
            new ActionDefinition('keyboard.press', 'press', 'Press key', 'Presses a key, with modifiers held: Enter, Tab, Control+a, Shift+Tab',
                [new ActionField('key', ActionField::STRING, 'Key', true, 'A character or ' . implode(', ', array_keys(self::KEYS)), 'Enter, Tab, Control+a')]),

            new ActionDefinition('script.execute', 'execute', 'Run script', 'Runs JavaScript in the page', [$script, $args], 'what the script returns',
                [new ActionOutput('result', ActionOutput::ANY, 'Result', '', 'What the script returns')]),
            new ActionDefinition('script.async', 'executeAsync', 'Run async script',
                'Runs JavaScript that calls its callback when done: const done = arguments[arguments.length - 1]',
                [$script, $args], 'what the script passes to its callback',
                [new ActionOutput('result', ActionOutput::ANY, 'Result', '', 'What the script passes to its callback')]),

            new ActionDefinition('window.list', 'windows', 'List windows', 'The windows of the session and the current one', returns: '{current, handles}', outputs: [
                new ActionOutput('current', ActionOutput::WINDOW, 'Current window', 'current'),
                new ActionOutput('handles', ActionOutput::LIST, 'Windows', 'handles', 'In the order they were opened', ActionOutput::WINDOW),
            ]),
            new ActionDefinition('window.switch', 'switchWindow', 'Switch window', 'Makes a window the current one',
                [new ActionField('handle', ActionField::WINDOW, 'Window', true)]),
            new ActionDefinition('window.open', 'openWindow', 'Open window', 'Opens a tab or a window, switches to it and goes to url when given', [
                new ActionField('type', ActionField::ENUM, 'Type', options: ['tab' => 'Tab', 'window' => 'Window'], default: 'tab'),
                new ActionField('url', ActionField::URL, 'URL', example: 'https://example.com'),
            ], 'the handle of the new window', [new ActionOutput('handle', ActionOutput::WINDOW, 'New window')]),
            new ActionDefinition('window.close', 'closeWindow', 'Close window', 'Closes the current window and switches to the first one left',
                returns: 'the handles left', outputs: [new ActionOutput('handles', ActionOutput::LIST, 'Windows left', '', null, ActionOutput::WINDOW)]),

            new ActionDefinition('wait', 'wait', 'Wait', 'Waits before the next step',
                [new ActionField('ms', ActionField::INTEGER, 'Milliseconds', true, min: 0, max: 10000)]),

            new ActionDefinition('module.stop', 'stopModuleAction', 'Stop a running action', 'Stops a module action that goes on in the background of the session (a recording)', [
                new ActionField('moduleAction', ActionField::ENUM, 'Action', true, options: self::stoppable()),
                new ActionField('missingOk', ActionField::BOOLEAN, 'Pass when it does not run', description: 'It ended by itself (its max time): the step passes, with no result', default: true),
            ], 'what the stop returned (the saved recording), null when it did not run'),
        ];

        $catalog = [];
        foreach ($definitions as $definition) {
            $catalog[$definition->name] = $definition;
        }

        return self::$catalog = $catalog;
    }


    /** W3C key values (WebDriver spec, "keys") */
    private const KEYS = [
        'enter' => "\u{E007}", 'return' => "\u{E006}", 'tab' => "\u{E004}", 'backspace' => "\u{E003}", 'escape' => "\u{E00C}",
        'esc' => "\u{E00C}", 'space' => ' ', 'delete' => "\u{E017}", 'insert' => "\u{E016}", 'home' => "\u{E011}", 'end' => "\u{E010}",
        'pageup' => "\u{E00E}", 'pagedown' => "\u{E00F}", 'arrowleft' => "\u{E012}", 'arrowup' => "\u{E013}",
        'arrowright' => "\u{E014}", 'arrowdown' => "\u{E015}", 'left' => "\u{E012}", 'up' => "\u{E013}", 'right' => "\u{E014}",
        'down' => "\u{E015}", 'shift' => "\u{E008}", 'control' => "\u{E009}", 'ctrl' => "\u{E009}", 'alt' => "\u{E00A}",
        'meta' => "\u{E03D}", 'cmd' => "\u{E03D}",
        'f1' => "\u{E031}", 'f2' => "\u{E032}", 'f3' => "\u{E033}", 'f4' => "\u{E034}", 'f5' => "\u{E035}", 'f6' => "\u{E036}",
        'f7' => "\u{E037}", 'f8' => "\u{E038}", 'f9' => "\u{E039}", 'f10' => "\u{E03A}", 'f11' => "\u{E03B}", 'f12' => "\u{E03C}",
    ];

    private const BUTTONS = ['left' => 0, 'middle' => 1, 'right' => 2];

    public static function exists(string $action): bool
    {
        return isset(self::catalog()[$action]);
    }

    public static function unknown(string $action): BadRequestHttpException
    {
        return new BadRequestHttpException(sprintf('Unknown action "%s": %s', $action, implode(', ', array_keys(self::catalog()))));
    }

    public function run(WebDriver $webdriver, string $action, Params $p): mixed
    {
        $method = (self::catalog()[$action] ?? throw self::unknown($action))->method;

        return $this->{$method}($webdriver, $p);
    }

    // navigation

    private function navigate(WebDriver $wd, Params $p): null
    {
        $wd->executeW3C(new NavigateToCommand(self::url($p->string('url'))));

        return null;
    }

    private function back(WebDriver $wd, Params $p): null
    {
        $wd->executeW3C(new NavigateBackCommand());

        return null;
    }

    private function forward(WebDriver $wd, Params $p): null
    {
        $wd->executeW3C(new NavigateForwardCommand());

        return null;
    }

    private function refresh(WebDriver $wd, Params $p): null
    {
        $wd->executeW3C(new RefreshPageCommand());

        return null;
    }

    // element

    /** How many elements Find elements and Attribute of elements give at most */
    private const MAX_FOUND = 50;

    /** An attribute (getAttribute) or a property (e[name]: the full URL of href, the value typed) of e, in a script */
    private const READ_JS = 'const read = (e, n, prop) => { if (!prop) return e.getAttribute(n); const v = e[n];'
        . ' return v === undefined || v === null ? e.getAttribute(n) : (typeof v === "object" ? String(v) : v); };';

    /** @return list<array{ref: string, tag: string, text: string, rect: array, visible: bool, attributes: array<string, ?string>}> */
    private function find(WebDriver $wd, Params $p): array
    {
        $ids = self::elements($wd, $p);

        return $ids === [] ? [] : $this->describe($wd, $ids, $p);
    }

    /**
     * @param list<string> $ids
     * @return list<array{ref: string, tag: string, text: string, rect: array, visible: bool, attributes: array<string, ?string>}>
     */
    private function describe(WebDriver $wd, array $ids, Params $p): array
    {
        $names = array_values(array_filter(array_map(static fn (mixed $n): string => trim((string) $n), $p->list('attributes')), static fn (string $n): bool => $n !== ''));

        $found = (array) $wd->executeW3C(new ExecuteScriptCommand(
            self::READ_JS . ' return arguments[0].map((e) => { const r = e.getBoundingClientRect(); const s = getComputedStyle(e);'
            . ' return {tag: e.tagName.toLowerCase(), text: (e.innerText || e.value || "").trim().slice(0, 200),'
            . ' rect: {x: r.x, y: r.y, width: r.width, height: r.height},'
            . ' visible: r.width > 0 && r.height > 0 && s.visibility !== "hidden" && s.display !== "none",'
            . ' attributes: Object.fromEntries(arguments[1].map((n) => [n, read(e, n, arguments[2])]))}; });',
            [self::refs($ids), $names, self::property($p)],
        ));

        // the ref first: a later step searches inside the element by it (Inside element)
        return array_map(static fn (mixed $one, string $id): array => ['ref' => $id] + (array) $one, $found, $ids);
    }

    /** @return array{ref: string, tag: string, text: string, rect: array, visible: bool, attributes: array<string, ?string>} the match number "index" */
    private function findOne(WebDriver $wd, Params $p): array
    {
        $ids = self::elements($wd, $p, all: true);
        $n = (int) ($p->optionalNumber('index') ?? $p->optionalString('index') ?? 1);
        $i = $n < 0 ? count($ids) + $n : $n - 1;
        if ($ids === [] || $n === 0 || !isset($ids[$i])) {
            throw new BadRequestHttpException($ids === []
                ? sprintf('No element matches "%s"', $p->string('selector'))
                : sprintf('"%s" has no match number %d (%d found)', $p->string('selector'), $n, count($ids)));
        }

        return $this->describe($wd, [(string) $ids[$i]], $p)[0];
    }

    /** @return list<?string> an attribute of every element found, in the order of the page */
    private function attributes(WebDriver $wd, Params $p): array
    {
        $ids = self::elements($wd, $p);
        if ($ids === []) {
            return [];
        }

        return (array) $wd->executeW3C(new ExecuteScriptCommand(
            self::READ_JS . ' return arguments[0].map((e) => { const v = read(e, arguments[1], arguments[2]); return v === null ? null : String(v); });',
            [self::refs($ids), $p->string('name'), self::property($p)],
        ));
    }

    private function clickElement(WebDriver $wd, Params $p): null
    {
        $wd->executeW3C(new ElementClickCommand(self::element($wd, $p)));

        return null;
    }

    private function typeInto(WebDriver $wd, Params $p): null
    {
        $element = self::element($wd, $p);
        if (Project::space() !== null) {
            return $this->typeByKeys($wd, $element, $p);
        }
        $wd->executeW3C(new ElementChangeValueCommand($element, $p->string('text')));

        return null;
    }

    /**
     * WebDriver types a path into a file field as an upload of that file, from the computer the browser
     * runs on. Pressed keys never do, whatever the page says its field is: so types a user of a space
     */
    private function typeByKeys(WebDriver $wd, string $element, Params $p): null
    {
        $file = $wd->executeW3C(new ExecuteScriptCommand(
            'const e = arguments[0]; if (e.type === "file") return true; e.scrollIntoView({block: "nearest"}); e.focus();'
            . ' try { e.setSelectionRange(e.value.length, e.value.length); } catch {} return false;',
            [[FindConstants::ELEMENT => $element]],
        ));
        if ($file !== false) {
            throw new BadRequestHttpException('A file field takes a path on the computer of the API: only its owner may give one');
        }

        return $this->typeKeys($wd, $p);
    }

    private function clear(WebDriver $wd, Params $p): null
    {
        $wd->executeW3C(new ElementClearCommand(self::element($wd, $p)));

        return null;
    }

    private function text(WebDriver $wd, Params $p): string
    {
        return (string) $wd->executeW3C(new GetElementTextCommand(self::element($wd, $p)));
    }

    private function attribute(WebDriver $wd, Params $p): ?string
    {
        if (self::property($p)) {
            $value = $wd->executeW3C(new ExecuteScriptCommand(self::READ_JS . ' return read(arguments[0], arguments[1], true);',
                [[FindConstants::ELEMENT => self::element($wd, $p)], $p->string('name')]));

            return $value === null ? null : (string) $value;
        }
        $value = $wd->executeW3C(new GetElementAttributeCommand(self::element($wd, $p), $p->string('name')));

        return $value === null ? null : (string) $value;
    }

    // mouse

    private function clickAt(WebDriver $wd, Params $p): null
    {
        $button = self::BUTTONS[$p->optionalString('button', 'left')] ?? throw new BadRequestHttpException('button is left, middle or right');
        $press = [['type' => 'pointerDown', 'button' => $button], ['type' => 'pointerUp', 'button' => $button]];

        self::actions($wd, [self::pointer([self::moveTo($p), ...$press, ...($p->bool('double') ? $press : [])])]);

        return null;
    }

    private function move(WebDriver $wd, Params $p): null
    {
        self::actions($wd, [self::pointer([self::moveTo($p)])]);

        return null;
    }

    private function scroll(WebDriver $wd, Params $p): null
    {
        $deltaX = $p->optionalNumber('deltaX');
        $deltaY = $p->optionalNumber('deltaY');
        if ($deltaX === null && $deltaY === null) {
            throw new BadRequestHttpException('scroll needs deltaY and/or deltaX');
        }
        $x = $p->optionalNumber('x');
        $y = $p->optionalNumber('y');
        if ($x === null || $y === null) {
            [$width, $height] = $wd->executeCDP(new CdpCall('Runtime.evaluate', ['expression' => '[innerWidth, innerHeight]', 'returnByValue' => true]))['result']['value'] ?? [800, 600];
            $x ??= $width / 2;
            $y ??= $height / 2;
        }

        self::actions($wd, [[
            'type' => 'wheel',
            'id' => 'wheel',
            'actions' => [[
                'type' => 'scroll', 'origin' => 'viewport', 'duration' => 0,
                'x' => (int) round($x), 'y' => (int) round($y),
                'deltaX' => (int) round($deltaX ?? 0), 'deltaY' => (int) round($deltaY ?? 0),
            ]],
        ]]);

        return null;
    }

    // keyboard

    private function typeKeys(WebDriver $wd, Params $p): null
    {
        $keys = [];
        foreach (mb_str_split($p->string('text')) as $char) {
            $keys[] = ['type' => 'keyDown', 'value' => $char];
            $keys[] = ['type' => 'keyUp', 'value' => $char];
        }
        self::actions($wd, [['type' => 'key', 'id' => 'keyboard', 'actions' => $keys]]);

        return null;
    }

    /** "Enter", "a", "Control+a", "Shift+Tab": the modifiers are held while the last key is pressed */
    private function press(WebDriver $wd, Params $p): null
    {
        $values = [];
        // the keys split by "+": a "+" that is a key itself ("+", "Control++") is kept
        $key = trim($p->string('key'));
        $names = $key === '+' ? ['+'] : (preg_split('/(?<=.)\+(?=.)/u', (string) preg_replace('/\+\+$/', "+\x00", $key)) ?: []);
        foreach ($names as $name) {
            $name = $name === "\x00" ? '+' : trim($name);
            $values[] = self::KEYS[strtolower($name)] ?? (mb_strlen($name) === 1 ? $name : throw new BadRequestHttpException(
                sprintf('Unknown key "%s": a character or one of %s', $name, implode(', ', array_keys(self::KEYS))),
            ));
        }

        $down = array_map(static fn (string $v): array => ['type' => 'keyDown', 'value' => $v], $values);
        $up = array_map(static fn (string $v): array => ['type' => 'keyUp', 'value' => $v], array_reverse($values));
        self::actions($wd, [['type' => 'key', 'id' => 'keyboard', 'actions' => [...$down, ...$up]]]);

        return null;
    }

    // script

    private function execute(WebDriver $wd, Params $p): mixed
    {
        return $wd->executeW3C(new ExecuteScriptCommand($p->string('script'), $p->list('args')));
    }

    /** The script gets a callback as its last argument: const done = arguments[arguments.length - 1] */
    private function executeAsync(WebDriver $wd, Params $p): mixed
    {
        return $wd->executeW3C(new ExecuteAsyncScriptCommand($p->string('script'), $p->list('args')));
    }

    // window

    /** @return array{current: string, handles: list<string>} */
    private function windows(WebDriver $wd, Params $p): array
    {
        return [
            'current' => (string) $wd->executeW3C(new GetCurrentWindowCommand()),
            'handles' => array_values((array) $wd->executeW3C(new GetWindowHandlesCommand())),
        ];
    }

    private function switchWindow(WebDriver $wd, Params $p): null
    {
        $wd->executeW3C(new SwitchToWindowCommand($p->string('handle')));

        return null;
    }

    private static function url(string $url): string
    {
        try {
            SpaceLimits::url($url);
        } catch (\InvalidArgumentException $e) {
            throw new BadRequestHttpException($e->getMessage(), $e);
        }

        return $url;
    }

    /** A new tab (or window), switched to, at url when given: its handle */
    private function openWindow(WebDriver $wd, Params $p): string
    {
        $type = WindowType::tryFrom($p->optionalString('type', 'tab')) ?? throw new BadRequestHttpException('type is tab or window');
        $handle = (string) $wd->executeW3C(new CreateWindowCommand($type))->handle;
        $wd->executeW3C(new SwitchToWindowCommand($handle));
        if (($url = $p->optionalString('url')) !== null) {
            $wd->executeW3C(new NavigateToCommand(self::url($url)));
        }

        return $handle;
    }

    /** Closes the current window and switches to the first one left: the handles left */
    private function closeWindow(WebDriver $wd, Params $p): array
    {
        $left = array_values((array) $wd->executeW3C(new CloseCurrentWindowCommand()));
        if ($left !== []) {
            $wd->executeW3C(new SwitchToWindowCommand((string) $left[0]));
        }

        return $left;
    }

    /** @return array<string, string> name => label of the stoppable module actions */
    private static function stoppable(): array
    {
        $options = [];
        try {
            foreach (ModuleActionCatalog::all()->all() as $definition) {
                if ($definition->stoppable) {
                    $options[$definition->name] = $definition->label . ' (' . substr((string) strrchr('\\' . $definition->module, '\\'), 1) . ')';
                }
            }
        } catch (\Throwable) {
            // no modules to list: none to stop
        }

        return $options;
    }

    private function stopModuleAction(WebDriver $wd, Params $p): mixed
    {
        $sessionId = (string) $wd->getSession()->sessionId;
        $actions = ModuleActionCatalog::all();
        $definition = $actions->find($p->string('moduleAction')) ?? throw new BadRequestHttpException(sprintf('No module action "%s"', $p->string('moduleAction')));
        if (!$definition->stoppable) {
            throw new BadRequestHttpException("$definition->name cannot be stopped");
        }
        if (!($definition->status($sessionId)?->isRunning() ?? false)) {
            if ($p->bool('missingOk', true)) {
                return null;
            }
            throw new \RuntimeException("$definition->name does not run in this session");
        }

        return $actions->stop($definition, $sessionId)->result;
    }

    private function wait(WebDriver $wd, Params $p): null
    {
        usleep(1000 * (int) max(0, min(10_000, $p->number('ms'))));

        return null;
    }

    // helpers

    /** The first element the selector matches: in the page, or inside the element "within" picks */
    private static function element(WebDriver $wd, Params $p): string
    {
        $scope = self::scope($wd, $p);
        if ($scope !== null && self::itself($p)) {
            return $scope;
        }

        return (string) $wd->executeW3C($scope === null
            ? new FindElementCommand(self::strategy($p), $p->string('selector'))
            : new FindElementInCommand($scope, self::strategy($p), $p->string('selector')));
    }

    /** @return list<string> the elements the selector matches (in the page, or inside "within"), up to MAX_FOUND */
    private static function elements(WebDriver $wd, Params $p, bool $all = false): array
    {
        $scope = self::scope($wd, $p);
        if ($scope !== null && self::itself($p)) {
            return [$scope];
        }
        $found = (array) $wd->executeW3C($scope === null
            ? new FindElementsCommand(self::strategy($p), $p->string('selector'))
            : new FindElementsInCommand($scope, self::strategy($p), $p->string('selector')));

        // all: findOne picks one of them by its number (-1 the last), past the first MAX_FOUND too
        return $all ? array_values($found) : array_slice($found, 0, self::MAX_FOUND);
    }

    /** The element to search in: match number withinIndex (1 the first, -1 the last) of the CSS selector "within"; null: the page */
    private static function scope(WebDriver $wd, Params $p): ?string
    {
        $element = trim((string) $p->optionalString('withinElement', ''));
        if ($element !== '') {
            // an element found before: still in the page, or the search fails as WebDriver says (stale element)
            return $element;
        }
        $within = trim((string) $p->optionalString('within', ''));
        if ($within === '') {
            return null;
        }
        $ids = array_values((array) $wd->executeW3C(new FindElementsCommand(FindStrategy::CSS_SELECTOR, $within)));
        $n = (int) ($p->optionalNumber('withinIndex') ?? $p->optionalString('withinIndex') ?? 1);
        $i = $n < 0 ? count($ids) + $n : $n - 1;
        if ($n === 0 || !isset($ids[$i])) {
            throw new BadRequestHttpException(sprintf('Inside: "%s" has no element number %d (%d found)', $within, $n, count($ids)));
        }

        return (string) $ids[$i];
    }

    /** Selector "." or ":scope" with Inside element / Inside: that element itself, by any Find by */
    private static function itself(Params $p): bool
    {
        return in_array(trim($p->string('selector')), ['.', ':scope'], true);
    }

    /** @param list<string> $ids @return list<array<string, string>> the elements as script arguments */
    private static function refs(array $ids): array
    {
        return array_map(static fn (string $id): array => [FindConstants::ELEMENT => $id], $ids);
    }

    private static function property(Params $p): bool
    {
        return $p->optionalString('read', 'attribute') === 'property';
    }

    private static function strategy(Params $p): FindStrategy
    {
        return self::STRATEGIES[$p->optionalString('using', 'css')] ?? throw new BadRequestHttpException(sprintf('using is one of %s', implode(', ', array_keys(self::STRATEGIES))));
    }

    private static function moveTo(Params $p): array
    {
        return ['type' => 'pointerMove', 'duration' => 0, 'origin' => 'viewport', 'x' => (int) round($p->number('x')), 'y' => (int) round($p->number('y'))];
    }

    private static function pointer(array $actions): array
    {
        return ['type' => 'pointer', 'id' => 'mouse', 'parameters' => ['pointerType' => 'mouse'], 'actions' => $actions];
    }

    /** @param list<array<string, mixed>> $sources */
    private static function actions(WebDriver $wd, array $sources): void
    {
        $wd->executeW3C(new PerformActionsCommand($sources));
        $wd->executeW3C(new ReleaseActionsCommand());
    }
}
