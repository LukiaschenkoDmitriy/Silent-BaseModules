<?php declare(strict_types=1);

namespace Modules\Telegram;

use Silent\Core\Module\Module;

/**
 * A Telegram bot of the project, through the Bot API (no library: symfony/http-client).
 *
 *   telegram.send   a message, with a picture and buttons: links, save, delete, a scenario to run when
 *                   pressed (queued in telegram.hooks), press buttons it waits for (Wait for a press)
 *   telegram.ask    asks a question (buttons if given) and waits for the reply: a 2FA code, a yes/no
 *
 * The bot itself: bin/silent telegram:bot (long polling, no public address needed). It keeps what the
 * chats write (Ask waits for it there), queues the presses of scenario buttons and answers /start,
 * /status. The chat has no say over the sessions: only a button a scenario sent runs something.
 * Only the chats allowed in the settings are listened to: a new one is pending until allowed
 * (the collection telegram.chats).
 *
 * Settings (module:settings Telegram): TelegramSettings, the token is a secret.
 * With the module Crm: Crm\TelegramForCrm (what it shows there, the presses as triggers of scenarios).
 * From code: Telegram::api()->sendMessage($chat, 'done');
 */
#[\Modules\Crm\Integration(Crm\TelegramForCrm::class)]
class Telegram extends Module
{
    public static function getDescription(): string
    {
        return 'Telegram bot: sends messages with pictures and buttons (links, a scenario to run), asks and waits for a reply or a press (telegram:bot)';
    }

    public static function settingsClass(): ?string
    {
        return TelegramSettings::class;
    }

    public static function settings(): TelegramSettings
    {
        $settings = parent::settings();
        \assert($settings instanceof TelegramSettings);

        return $settings;
    }

    public static function actions(): array
    {
        return [Action\SendMessage::class, Action\Ask::class];
    }

    public static function collections(): array
    {
        return [Collection\Chats::class, Collection\Messages::class, Collection\Saved::class, Collection\Hooks::class, Collection\Bot::class];
    }

    /** The Bot API with the token of the settings */
    public static function api(): BotApi
    {
        return BotApi::fromSettings();
    }

    /**
     * The chat to write to: the one given, else the default chat, else the only allowed chat
     *
     * @throws \RuntimeException none of them
     */
    public static function chat(?string $chat = null): string
    {
        $chat = trim((string) $chat);
        // "Dima (1054932750)", as a list of chats shows it: the id
        if (preg_match('/\((-?\d+)\)$/', $chat, $m)) {
            return $m[1];
        }
        if ($chat !== '') {
            return $chat;
        }
        $settings = self::settings();
        if (trim((string) $settings->defaultChat) !== '') {
            return trim((string) $settings->defaultChat);
        }
        $allowed = array_values(array_filter(array_map('trim', $settings->allowedChats)));
        if (count($allowed) === 1) {
            return $allowed[0];
        }

        throw new \RuntimeException('No chat to write to: set Default chat in the settings of Telegram, or give Chat (write /start to the bot to learn the id of a chat)');
    }
}
