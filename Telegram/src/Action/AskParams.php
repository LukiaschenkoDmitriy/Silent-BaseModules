<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

use Modules\Telegram\Collection\Chats;
use Silent\Core\Module\Params\Param;

/** What Ask and wait asks */
final class AskParams
{
    /** @param list<string> $buttons */
    public function __construct(
        #[Param('Question', 'What to ask', example: 'Enter the code from the SMS', multiline: true)]
        public string $question,

        #[Param('Buttons', 'Answers to pick from, as buttons under the question (empty: any text is the answer)', items: 'string')]
        public array $buttons = [],

        #[Param('Chat', 'The chat id (empty: Default chat of the settings)', example: '123456789', choices: 'chats')]
        public ?string $chat = null,

        #[Param('Screenshot', 'Send a screenshot of the session with the question')]
        public bool $screenshot = false,

        #[Param('Timeout', 'Seconds to wait for the reply (empty: Ask timeout of the settings)', min: 5, max: 86400)]
        public ?int $timeout = null,
    ) {
        if (trim($question) === '') {
            throw new \InvalidArgumentException('question: give a question');
        }
    }

    /** @return array<string, string> */
    public static function chats(): array
    {
        return Chats::choices();
    }
}
