<?php declare(strict_types=1);

namespace Modules\Telegram;

use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * The Telegram Bot API (https://core.telegram.org/bots/api): plain HTTPS, JSON answers.
 * Messages go as plain text (no parse mode: nothing to escape); longer than 4096 characters, in parts.
 * SILENT_TELEGRAM_API: another address than https://api.telegram.org (a local Bot API server).
 */
final class BotApi
{
    public const TEXT_MAX = 4096;
    public const CAPTION_MAX = 1024;

    private static ?HttpClientInterface $client = null;

    public function __construct(private readonly string $token)
    {
        if (!preg_match('/^\d+:[\w-]+$/', $token)) {
            throw new \RuntimeException('The bot token looks wrong: it is like 123456789:AA... (from @BotFather)');
        }
    }

    /** With the token of the settings */
    public static function fromSettings(): self
    {
        $token = trim((string) Telegram::settings()->botToken);
        if ($token === '') {
            throw new \RuntimeException('No bot token: set Bot token in the settings of Telegram (from @BotFather)');
        }

        return new self($token);
    }

    /** The HTTP client to use instead (tests); null: a real one again */
    public static function useClient(?HttpClientInterface $client): void
    {
        self::$client = $client;
    }

    /**
     * Calls a method of the Bot API
     *
     * @param array<string, mixed> $params
     * @param array<string, array{name: string, type: string, data: string}> $files uploaded as multipart
     * @throws BotApiException Telegram refused it, or no answer
     */
    public function call(string $method, array $params = [], array $files = [], float $timeout = 30): mixed
    {
        $url = rtrim(getenv('SILENT_TELEGRAM_API') ?: 'https://api.telegram.org', '/') . '/bot' . $this->token . '/' . $method;
        $options = ['timeout' => $timeout, 'max_duration' => $timeout + 10];
        if ($files === []) {
            $options['json'] = $params === [] ? new \stdClass() : $params;
        } else {
            $boundary = 'silent' . bin2hex(random_bytes(12));
            $options['headers'] = ['Content-Type' => "multipart/form-data; boundary=$boundary"];
            $options['body'] = self::multipart($boundary, $params, $files);
        }
        try {
            $response = (self::$client ??= HttpClient::create())->request('POST', $url, $options);
            $body = json_decode($response->getContent(false), true);
        } catch (TransportExceptionInterface $e) {
            // the message would carry the url, and so the token
            throw new BotApiException("$method: no answer from Telegram (" . str_replace($this->token, '***', $e->getMessage()) . ')', 0, $e);
        }
        if (!is_array($body) || !($body['ok'] ?? false)) {
            $error = is_array($body) ? (string) ($body['description'] ?? 'refused') : 'not JSON (HTTP ' . $response->getStatusCode() . ')';
            throw new BotApiException("$method: $error", (int) (is_array($body) ? ($body['error_code'] ?? 0) : 0));
        }

        return $body['result'] ?? null;
    }

    /** @return array<string, mixed> the bot: id, username, first_name */
    public function getMe(): array
    {
        return (array) $this->call('getMe');
    }

    /**
     * Sends a text: in several messages beyond 4096 characters (the buttons under the last)
     *
     * @param ?list<string> $buttons answer buttons under the message (their text comes back)
     * @param ?array<string, mixed> $markup a keyboard of its own (Buttons::parse()), instead of $buttons
     * @param ?string $parseMode HTML, or null for plain text
     * @return array<string, mixed> the (last) message sent
     */
    public function sendMessage(string $chat, string $text, ?array $buttons = null, bool $silent = false, ?int $replyTo = null, ?string $parseMode = null, ?array $markup = null): array
    {
        $markup ??= $buttons ? self::keyboard($buttons) : null;
        // an empty one (or only spaces) is refused; HTML is cut between tags, those open closed and opened again
        $text = trim($parseMode === null ? $text : strip_tags($text)) === '' ? '(empty)' : $text;
        $parts = self::split($text, self::TEXT_MAX, $parseMode !== null);
        $sent = [];
        foreach ($parts as $i => $part) {
            $params = ['chat_id' => $chat, 'text' => $part, 'disable_notification' => $silent, 'link_preview_options' => ['is_disabled' => true]];
            if ($parseMode !== null) {
                $params['parse_mode'] = $parseMode;
            }
            if ($i === array_key_last($parts) && $markup !== null) {
                $params['reply_markup'] = $markup;
            }
            if ($i === 0 && $replyTo !== null) {
                $params['reply_parameters'] = ['message_id' => $replyTo, 'allow_sending_without_reply' => true];
            }
            $sent = (array) $this->call('sendMessage', $params);
        }

        return $sent;
    }

    /**
     * Sends a picture with a caption (a longer caption goes in a message before it)
     *
     * @param string $photo the PNG itself, or the address of a picture (Telegram fetches it)
     * @param ?list<string> $buttons
     * @param ?array<string, mixed> $markup
     * @return array<string, mixed> the message of the picture
     */
    public function sendPhoto(string $chat, string $photo, string $caption = '', ?array $buttons = null, bool $silent = false, string $name = 'screenshot.png', ?string $parseMode = null, ?array $markup = null): array
    {
        $markup ??= $buttons ? self::keyboard($buttons) : null;
        if (!self::captionFits($caption, $parseMode !== null)) {
            $this->sendMessage($chat, $caption, silent: $silent, parseMode: $parseMode);
            $caption = '';
        }
        $params = ['chat_id' => $chat, 'caption' => $caption, 'disable_notification' => $silent];
        if ($parseMode !== null && $caption !== '') {
            $params['parse_mode'] = $parseMode;
        }
        if ($markup !== null) {
            $params['reply_markup'] = $markup;
        }
        if (self::isUrl($photo)) {
            return (array) $this->call('sendPhoto', ['photo' => $photo] + $params, timeout: 60);
        }
        $params['disable_notification'] = $silent ? 'true' : 'false';

        return (array) $this->call('sendPhoto', $params, ['photo' => ['name' => $name, 'type' => 'image/png', 'data' => $photo]], 60);
    }

    public static function isUrl(string $value): bool
    {
        return (bool) preg_match('~^https?://\S+$~i', $value);
    }

    /** @param array<string, mixed> $markup */
    public function editMarkup(string $chat, int $messageId, array $markup): void
    {
        $this->call('editMessageReplyMarkup', ['chat_id' => $chat, 'message_id' => $messageId, 'reply_markup' => $markup]);
    }

    /** @return list<array<string, mixed>> the updates after $offset; waits up to $wait seconds for one */
    public function getUpdates(int $offset, int $wait = 25): array
    {
        return array_values((array) $this->call('getUpdates', [
            'offset' => $offset,
            'timeout' => $wait,
            'allowed_updates' => ['message', 'callback_query'],
        ], timeout: $wait + 10));
    }

    public function answerCallback(string $id, string $text = ''): void
    {
        $this->call('answerCallbackQuery', ['callback_query_id' => $id, 'text' => $text]);
    }

    public function deleteMessage(string $chat, int $messageId): void
    {
        $this->call('deleteMessage', ['chat_id' => $chat, 'message_id' => $messageId]);
    }

    /**
     * Buttons in rows of up to 3 (fewer for long ones); the text of a button is what comes back
     *
     * @param list<string> $buttons
     * @return array{inline_keyboard: list<list<array{text: string, callback_data: string}>>}
     */
    public static function keyboard(array $buttons): array
    {
        $rows = [];
        $row = [];
        foreach ($buttons as $button) {
            $button = trim((string) $button);
            if ($button === '') {
                continue;
            }
            $row[] = ['text' => $button, 'callback_data' => Buttons::pressData($button)];
            // a long label has a row of its own; short ones go three in a row
            if (mb_strlen($button) > 12 && count($row) > 1) {
                $rows[] = array_slice($row, 0, -1);
                $row = [end($row)];
            }
            if (count($row) === (mb_strlen($button) > 12 ? 1 : 3)) {
                $rows[] = $row;
                $row = [];
            }
        }
        if ($row !== []) {
            $rows[] = $row;
        }
        // a label cut to 64 bytes sends data of its own: the answer is the whole label (Buttons::label)
        $rows = Buttons::distinct($rows);

        return ['inline_keyboard' => $rows];
    }

    /** @return list<string> the text in parts of at most $max characters, cut at a line end where there is one */
    /** Whether a caption is in the 1024 Telegram takes: of what is seen, not of the tags and &lt; */
    public static function captionFits(string $caption, bool $html = false): bool
    {
        return self::length($caption, $html) <= self::CAPTION_MAX;
    }

    /** The length Telegram counts: UTF-16 units (an emoji is 2) of what is seen */
    public static function length(string $text, bool $html = false): int
    {
        if ($html) {
            $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return intdiv(strlen((string) mb_convert_encoding($text, 'UTF-16LE', 'UTF-8')), 2);
    }

    /**
     * A text in parts of $max at most (as Telegram counts), at the end of a line when there is one in the
     * second half; HTML is cut between tags and &…;, the tags open at a cut closed there and opened again
     *
     * @return list<string>
     */
    public static function split(string $text, int $max, bool $html = false): array
    {
        if (self::length($text, $html) <= $max) {
            return [$text];
        }
        preg_match_all($html ? '/<[^>]*>|&[#a-zA-Z0-9]+;|./su' : '/./su', $text, $m);
        $parts = [];
        $prefix = '';   // the tags open where the part starts
        $atoms = [];    // [atom, units]
        $len = 0;
        $open = [];     // open tags: [name, the tag]
        $break = null;  // after the last "\n": [atoms there, the open tags there]
        $close = static fn (array $tags): string => implode('', array_map(static fn (array $t): string => "</{$t[0]}>", array_reverse($tags)));
        $reopen = static fn (array $tags): string => implode('', array_column($tags, 1));
        foreach ($m[0] as $atom) {
            $isTag = $html && $atom[0] === '<';
            $units = $isTag ? 0 : self::length($html && $atom[0] === '&' ? html_entity_decode($atom, ENT_QUOTES | ENT_HTML5, 'UTF-8') : $atom);
            if ($len + $units > $max && $atoms !== []) {
                [$cutAt, $openAt] = $break !== null && $break[2] >= $max / 2 ? $break : [count($atoms), $open, $len];
                $parts[] = $prefix . implode('', array_column(array_slice($atoms, 0, $cutAt), 0)) . $close($openAt);
                $atoms = array_slice($atoms, $cutAt);
                $prefix = $reopen($openAt);
                $len = array_sum(array_column($atoms, 1));
                $break = null;
            }
            if ($isTag && preg_match('/^<(\/?)([a-z][a-z-]*)/i', $atom, $t)) {
                if ($t[1] === '') {
                    $open[] = [strtolower($t[2]), $atom];
                } else {
                    for ($k = count($open) - 1; $k >= 0; $k--) {
                        if ($open[$k][0] === strtolower($t[2])) {
                            array_splice($open, $k, 1);
                            break;
                        }
                    }
                }
            }
            $atoms[] = [$atom, $units];
            $len += $units;
            if ($atom === "\n") {
                $break = [count($atoms), $open, $len];
            }
        }
        $parts[] = $prefix . implode('', array_column($atoms, 0)) . $close([]);

        return array_values(array_filter($parts, static fn (string $p): bool => trim($html ? strip_tags($p) : $p) !== ''));
    }

    /**
     * @param array<string, mixed> $params
     * @param array<string, array{name: string, type: string, data: string}> $files
     */
    private static function multipart(string $boundary, array $params, array $files): string
    {
        $body = '';
        foreach ($params as $name => $value) {
            $value = is_bool($value) ? ($value ? 'true' : 'false') : (is_array($value) ? json_encode($value, JSON_UNESCAPED_UNICODE) : (string) $value);
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"\r\n\r\n$value\r\n";
        }
        foreach ($files as $name => $file) {
            $filename = str_replace(['"', "\r", "\n"], '', $file['name']);
            $body .= "--$boundary\r\nContent-Disposition: form-data; name=\"$name\"; filename=\"$filename\"\r\nContent-Type: {$file['type']}\r\n\r\n{$file['data']}\r\n";
        }

        return $body . "--$boundary--\r\n";
    }
}
