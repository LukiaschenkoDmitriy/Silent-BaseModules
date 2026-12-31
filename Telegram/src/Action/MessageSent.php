<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

/** What Send a message gives the next steps */
final class MessageSent
{
    public function __construct(
        /** The chat it went to */
        public readonly string $chat,
        /** The id Telegram gave the message */
        public readonly int $messageId,
        public readonly string $text,
        /** A screenshot went with it */
        public readonly bool $photo = false,
        /** The label of the press button pressed (Wait for a press); null: it did not wait */
        public readonly ?string $pressed = null,
        /** Who pressed it */
        public readonly ?string $pressedBy = null,
    ) {}
}
