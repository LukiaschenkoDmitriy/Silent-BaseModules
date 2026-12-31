<?php declare(strict_types=1);

namespace Modules\Telegram;

use Silent\Core\Command\CDP\CdpCall;
use Silent\Core\WebDriver\WebDriver;
use Silent\Core\WebDriver\WebDriverInterface;

/** Sends through the bot and keeps what it sent in the log of messages */
final class Messenger
{
    public function __construct(private readonly BotApi $api, private readonly Store $store) {}

    public static function default(): self
    {
        return new self(Telegram::api(), Store::default());
    }

    public function api(): BotApi
    {
        return $this->api;
    }

    /**
     * A text, with a picture if given: the PNG itself or its address. A picture Telegram cannot
     * fetch from its address is left out: the text goes alone, photoFailed says why.
     *
     * @param ?list<string> $buttons answer buttons (Ask)
     * @param ?array<string, mixed> $markup a keyboard of its own (Buttons::parse())
     * @return array<string, mixed> the message as Telegram gives it (message_id, chat, date), photoFailed
     */
    public function send(string $chat, string $text, ?string $photo = null, ?array $buttons = null, bool $silent = false, ?string $session = null, Format $format = Format::Plain, ?array $markup = null): array
    {
        [$body, $mode] = $format->render($text);
        $failed = null;
        // a text too long for a caption: the picture alone, the text (with the buttons) under it
        $apart = $photo !== null && !BotApi::captionFits($body, $mode !== null);
        if ($photo !== null) {
            try {
                $sent = $apart
                    ? $this->api->sendPhoto($chat, $photo, '', silent: $silent)
                    : $this->api->sendPhoto($chat, $photo, $body, $buttons, $silent, parseMode: $mode, markup: $markup);
            } catch (BotApiException $e) {
                if (!BotApi::isUrl($photo) || !self::pictureFailed($e)) {
                    throw $e;
                }
                $failed = $e->getMessage();
                $photo = null;
            }
        }
        if ($photo === null || $apart) {
            $sent = $this->api->sendMessage($chat, $body, $buttons, $silent, parseMode: $mode, markup: $markup);
        }
        $this->store->log([
            'direction' => 'out',
            'chat' => $chat,
            'chatTitle' => isset($sent['chat']) ? Store::title((array) $sent['chat']) : $chat,
            'text' => $text,
            'messageId' => (int) ($sent['message_id'] ?? 0),
            'photo' => $photo !== null,
            'buttons' => $buttons ?: ($markup !== null ? array_merge(...array_map(static fn (array $row): array => array_column($row, 'text'), $markup['inline_keyboard'] ?? [[]])) : null),
            'url' => Buttons::firstUrl($markup),
            'session' => $session,
        ], Telegram::settings()->keepMessages);

        return $sent + ($failed !== null ? ['photoFailed' => $failed] : []);
    }

    /** The visible part of the current tab of a session, as PNG */
    /**
     * Telegram could not take the picture at its address (not there, not a picture, too big): only
     * then the text goes alone. Another refusal (the caption, the chat) is an error of the message.
     */
    private static function pictureFailed(BotApiException $e): bool
    {
        $why = (string) preg_replace('/^\w+:\s*/', '', $e->getMessage());

        return $e->getCode() === 400 && (bool) preg_match('/wrong (?:file|remote file|type of the web page)|failed to get http url|webpage_(?:curl_failed|media_empty)|image_process_failed|photo_(?:invalid|ext_invalid|save_file_invalid)|photo_invalid_dimensions|file is too big|wrong padding|IMAGE_PROCESS/i', $why);
    }

    public static function screenshot(WebDriverInterface $webdriver): string
    {
        if (!$webdriver instanceof WebDriver) {
            throw new \RuntimeException('No screenshot: the session does not take CDP commands');
        }
        $shot = $webdriver->executeCDP(new CdpCall('Page.captureScreenshot', ['format' => 'png']));
        $png = base64_decode((string) ($shot['data'] ?? ''), true);
        if ($png === false || $png === '') {
            throw new \RuntimeException('The browser gave no screenshot');
        }

        return $png;
    }

    /** @return list<string> the chat ids of the settings that the bot listens to */
    public static function allowed(): array
    {
        return array_values(array_unique(array_filter(array_map(static fn ($c): string => trim((string) $c), Telegram::settings()->allowedChats))));
    }

    public static function isAllowed(string $chat): bool
    {
        return in_array($chat, self::allowed(), true);
    }
}
