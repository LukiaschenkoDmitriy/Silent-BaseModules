<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

/** The reply Ask and wait got */
final class Answer
{
    public function __construct(
        /** What was written, or the button pressed */
        public readonly string $text,
        public readonly string $chat,
        /** Who answered: @username or the name */
        public readonly string $from = '',
        /** A button was pressed */
        public readonly bool $button = false,
    ) {}
}
