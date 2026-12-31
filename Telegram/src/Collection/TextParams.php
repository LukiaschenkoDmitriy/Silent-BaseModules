<?php declare(strict_types=1);

namespace Modules\Telegram\Collection;

use Silent\Core\Module\Params\Param;

final class TextParams
{
    public function __construct(
        #[Param('Text', example: 'Hello from Silent', multiline: true)]
        public string $text = 'Hello from Silent: the bot reaches this chat',
    ) {}
}
