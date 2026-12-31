<?php declare(strict_types=1);

namespace Modules\Telegram\Collection;

use Silent\Core\Module\Params\Param;

final class SendParams
{
    public function __construct(
        #[Param('Text', example: 'Hello from Silent', multiline: true)]
        public string $text,

        #[Param('Chat', 'The chat id (empty: Default chat of the settings)', choices: 'chats')]
        public ?string $chat = null,
    ) {}

    /** @return array<string, string> */
    public static function chats(): array
    {
        return Chats::choices();
    }
}
