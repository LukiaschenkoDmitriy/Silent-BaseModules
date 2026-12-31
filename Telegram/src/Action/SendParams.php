<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

use Modules\Telegram\Buttons;
use Modules\Telegram\Collection\Chats;
use Modules\Telegram\Format;
use Silent\Core\Module\Params\Param;

/** What Send a message sends */
final class SendParams
{
    /**
     * @param list<ButtonParams> $buttons
     */
    public function __construct(
        #[Param('Text', 'What to write. Plain: longer than 4096 characters goes in several messages; with a picture, 1024 at most (the caption)', example: "**{{ item.title }}**\n{{ item.price }}", multiline: true, markup: '@format')]
        public string $text = '',

        #[Param('Format', 'Plain: as written. Markdown: **bold**, _italic_, __underlined__, ~~struck~~, ||spoiler||, `code`, [link](https://…), "> " a quote; a value of a template cannot break it. HTML: <b>, <i>, <a href="…">, as Telegram takes it')]
        public Format $format = Format::Plain,

        #[Param('Buttons', 'Under the message, in rows (New row starts one). All but links need the bot to run (telegram:bot); a scenario, something that runs scenarios too', items: ButtonParams::class)]
        public array $buttons = [],

        #[Param('Image URL', 'A picture from this address (the photo of an offer) with the text as its caption; Telegram fetches it. One it cannot fetch is left out', example: 'https://…/image.jpg')]
        public ?string $imageUrl = null,

        #[Param('Screenshot', 'Send a screenshot of the session with the text as its caption (Image URL comes first)')]
        public bool $screenshot = false,

        #[Param('Chat', 'The chat id (empty: Default chat of the settings)', example: '123456789', choices: 'chats')]
        public ?string $chat = null,

        #[Param('Silent', 'Deliver without a sound')]
        public bool $silent = false,

        #[Param('Wait for a press', 'The step waits until an Answer button is pressed: its label is the output Pressed')]
        public bool $wait = false,

        #[Param('Wait at most', 'Seconds (empty: Ask timeout of the settings)', example: '300', relevantWhen: 'wait')]
        public ?int $timeout = null,
    ) {
        $image = trim((string) $imageUrl);
        if (trim($text) === '' && !$screenshot && $image === '') {
            throw new \InvalidArgumentException('text: give a text, an Image URL, or turn Screenshot on');
        }
        if ($image !== '' && !preg_match('~^https?://\S+$~i', $image)) {
            throw new \InvalidArgumentException('imageUrl: an address, https://…');
        }
        if ($wait && !array_filter($buttons, static fn (ButtonParams $b): bool => $b->does === ButtonAction::Answer)) {
            throw new \InvalidArgumentException('wait: Wait for a press needs an Answer button');
        }
        if ($timeout !== null && $timeout < 1) {
            throw new \InvalidArgumentException('timeout: at least 1 second');
        }
    }

    /**
     * The old shape: buttons as lines ("Open → https://…", "Reply → scenario:X", "Yes → press"), with
     * data, runIn, setup, closeAfter and once of all the scenario buttons
     *
     * @param array<string, mixed> $raw
     * @return array<string, mixed>
     */
    public static function upgrade(array $raw): array
    {
        if (!is_string($raw['buttons'] ?? null)) {
            return $raw;
        }
        $shared = array_intersect_key($raw, array_flip(['data', 'runIn', 'setup', 'closeAfter', 'once']));
        $raw['buttons'] = Buttons::cardsOf($raw['buttons'], $shared);
        foreach (array_keys($shared) as $key) {
            unset($raw[$key]);
        }

        return $raw;
    }

    /**
     * @param ?callable(ButtonParams): string $hook keeps a scenario button (Buttons::markup)
     * @return ?array<string, mixed> the keyboard of the buttons
     */
    public function markup(?callable $hook = null): ?array
    {
        return Buttons::markup($this->buttons, $hook);
    }

    /** @return array<string, string> the allowed chats: id => title */
    public static function chats(): array
    {
        return Chats::choices();
    }
}
