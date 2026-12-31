<?php declare(strict_types=1);

namespace Modules\Telegram;

/** Telegram refused a call of the Bot API (its description and error code), or did not answer */
final class BotApiException extends \RuntimeException
{
}
