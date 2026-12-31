<?php declare(strict_types=1);

namespace Modules\Telegram;

use Silent\Core\Module\Params\Param;

/** Module-wide settings of Telegram (bin/silent module:settings Telegram) */
final class TelegramSettings
{
    /** @param list<string> $allowedChats */
    public function __construct(
        #[Param('Bot token', 'The token @BotFather gave the bot (123456:ABC...). Not shown again once saved: leave it empty to keep it', example: '123456789:AA...', secret: true)]
        public ?string $botToken = null,

        #[Param('Default chat', 'Where messages go when a step gives no chat: a chat id (write /start to the bot to learn it). Empty: the only allowed chat', example: '123456789')]
        public ?string $defaultChat = null,

        #[Param('Allowed chats', 'The chat ids the bot listens to and answers; the others are pending in Chats until allowed', items: 'string')]
        public array $allowedChats = [],

        #[Param('Ask timeout', 'Seconds Ask waits for a reply when it does not give its own', min: 5, max: 86400)]
        public int $askTimeout = 300,

        #[Param('Keep messages', 'The log of messages keeps this many, the oldest go', min: 10, max: 10000)]
        public int $keepMessages = 500,
    ) {}
}
