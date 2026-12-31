<?php declare(strict_types=1);

namespace Modules\Telegram;

use Silent\Core\Project;

/**
 * What the module keeps, as JSON files of var/telegram (another process may write them at the same
 * time: the bot, an action of the API, so each change holds a lock):
 *
 *   chats.json      the chats that wrote to the bot: title, pending or blocked, when seen
 *   messages.json   the log of messages sent and received (Keep messages)
 *   inbox.json      what the allowed chats wrote lately, for Ask: the bot puts it there
 *   bot.json        the bot process: pid, when it last asked Telegram, its offset
 *   asks/<session>.json   the question an Ask waits a reply to; <session>.send.json: the last Send a message
 *   hooks.json      the scenario buttons sent (what to run, where, with what data) and their presses,
 *                   waiting for whoever runs scenarios to take them
 */
final class Store
{
    public const INBOX_KEEP = 200;
    /** A bot that has not asked Telegram for this long is taken as stopped */
    public const BOT_ALIVE = 90;
    /** Scenario buttons kept (the oldest go first), presses kept */
    public const HOOKS_KEEP = 2000;
    public const PRESSES_KEEP = 300;

    public const PRESS_WAITING = 'waiting';
    /** Something took it to run its scenario: how it went comes with handlePress() */
    public const PRESS_TAKEN = 'taken';
    public const PRESS_STARTED = 'started';
    public const PRESS_FAILED = 'failed';

    public function __construct(private readonly string $dir) {}

    public static function default(): self
    {
        // one directory named for the project would be that of every space
        return new self((Project::space() === null ? getenv('SILENT_TELEGRAM_DIR') : false) ?: Telegram::varDir());
    }

    public function dir(): string
    {
        return $this->dir;
    }

    /** @return array<mixed> what the file holds, [] when there is none */
    public function read(string $file): array
    {
        $path = $this->path($file);
        if (!is_file($path)) {
            return [];
        }
        $data = json_decode((string) file_get_contents($path), true);

        return is_array($data) ? $data : [];
    }

    /**
     * Changes a file under a lock: $change gets what it holds and returns what it is to hold
     * (null: delete the file)
     *
     * @param callable(array<mixed>): ?array<mixed> $change
     * @return ?array<mixed> what it holds now
     */
    public function update(string $file, callable $change): ?array
    {
        $path = $this->path($file);
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException("Unable to create $dir");
        }
        $lock = fopen($path . '.lock', 'c');
        if ($lock === false) {
            throw new \RuntimeException("Unable to lock $path");
        }
        try {
            flock($lock, LOCK_EX);
            $data = $change($this->read($file));
            if ($data === null) {
                @unlink($path);
            } else {
                $tmp = $path . '.' . getmypid() . '.tmp';
                file_put_contents($tmp, json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));
                rename($tmp, $path);
            }

            return $data;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    // --- keyboards ------------------------------------------------------------------------------

    /**
     * The keyboard of a message changed, under a lock, from what the bot made of it last (else $base,
     * the one Telegram gave with a press): two buttons of one message marked one after another both
     * keep their mark
     *
     * @param array<string, mixed> $base
     * @param callable(array<string, mixed>): array<string, mixed> $change
     * @return array<string, mixed> the keyboard now
     */
    public function changeKeyboard(string $chat, int $messageId, array $base, callable $change): array
    {
        $key = "$chat:$messageId";
        $now = $base;
        $this->update('keyboards.json', static function (array $all) use ($key, $base, $change, &$now): array {
            $now = $change((array) ($all[$key]['markup'] ?? $base));
            unset($all[$key]);
            $all[$key] = ['markup' => $now, 'at' => time()];

            return array_slice($all, -300, null, true); // the newest ones: older messages are not pressed any more
        });

        return $now;
    }

    // --- chats ---------------------------------------------------------------------------------

    /** @return array<string, array<string, mixed>> chat id => what is known of it */
    public function chats(): array
    {
        return $this->read('chats.json');
    }

    /**
     * Notes a chat seen in an update
     *
     * @param array<string, mixed> $chat the chat of Telegram (id, type, title or first_name, username)
     * @return array<string, mixed> the chat as kept, with new: true the first time
     */
    public function seen(array $chat): array
    {
        $id = (string) $chat['id'];
        $kept = [];
        $this->update('chats.json', static function (array $chats) use ($id, $chat, &$kept): array {
            $old = $chats[$id] ?? null;
            $chats[$id] = [
                'id' => $id,
                'title' => self::title($chat),
                'type' => (string) ($chat['type'] ?? 'private'),
                'username' => $chat['username'] ?? null,
                'status' => $old['status'] ?? 'pending',
                'firstSeen' => $old['firstSeen'] ?? date(DATE_ATOM),
                'lastSeen' => date(DATE_ATOM),
            ];
            $kept = $chats[$id] + ['new' => $old === null];

            return $chats;
        });

        return $kept;
    }

    public function setChatStatus(string $id, string $status): void
    {
        $this->update('chats.json', static function (array $chats) use ($id, $status): array {
            $chats[$id] = ($chats[$id] ?? ['id' => $id, 'title' => $id, 'type' => '?', 'firstSeen' => date(DATE_ATOM)]) + [];
            $chats[$id]['status'] = $status;

            return $chats;
        });
    }

    public function forgetChat(string $id): void
    {
        $this->update('chats.json', static function (array $chats) use ($id): array {
            unset($chats[$id]);

            return $chats;
        });
    }

    /** @param array<string, mixed> $chat */
    public static function title(array $chat): string
    {
        $title = $chat['title'] ?? trim(($chat['first_name'] ?? '') . ' ' . ($chat['last_name'] ?? ''));
        if ($title === '' && isset($chat['username'])) {
            $title = '@' . $chat['username'];
        }

        return $title !== '' ? (string) $title : (string) $chat['id'];
    }

    // --- messages ------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> newest first */
    public function messages(): array
    {
        return array_reverse($this->read('messages.json'));
    }

    /**
     * Adds to the log of messages
     *
     * @param array<string, mixed> $message direction (in, out), chat, text, messageId, photo, from
     * @return array<string, mixed> as kept, with its id
     */
    public function log(array $message, int $keep = 500): array
    {
        $kept = [];
        $this->update('messages.json', static function (array $messages) use ($message, $keep, &$kept): array {
            $last = $messages === [] ? 0 : (int) ($messages[array_key_last($messages)]['id'] ?? 0);
            $kept = ['id' => (string) ($last + 1), 'at' => date(DATE_ATOM)] + $message;
            $messages[] = $kept;

            return array_values(array_slice($messages, -max(1, $keep)));
        });

        return $kept;
    }

    public function forgetMessage(string $id): void
    {
        $this->update('messages.json', static fn (array $messages): array => array_values(array_filter($messages, static fn (array $m): bool => (string) $m['id'] !== $id)));
    }

    // --- inbox ---------------------------------------------------------------------------------

    /**
     * What an allowed chat wrote (or the button it pressed), for Ask
     *
     * @param array<string, mixed> $entry chat, text, messageId, replyTo, from, button
     */
    public function receive(array $entry): void
    {
        $this->update('inbox.json', static function (array $inbox) use ($entry): array {
            $last = $inbox === [] ? 0 : (int) $inbox[array_key_last($inbox)]['seq'];
            $inbox[] = ['seq' => $last + 1, 'at' => microtime(true)] + $entry;

            return array_values(array_slice($inbox, -self::INBOX_KEEP));
        });
    }

    /** @return list<array<string, mixed>> oldest first */
    public function inbox(): array
    {
        return $this->read('inbox.json');
    }

    public function lastSeq(): int
    {
        $inbox = $this->inbox();

        return $inbox === [] ? 0 : (int) $inbox[array_key_last($inbox)]['seq'];
    }

    // --- saved ---------------------------------------------------------------------------------

    /**
     * Keeps a message saved by its button (once: saving it again changes nothing)
     *
     * @param array<string, mixed> $message chat, chatTitle, messageId, text, url, photo, by
     */
    public function save(array $message): void
    {
        $this->update('saved.json', static function (array $saved) use ($message): array {
            $id = $message['chat'] . ':' . $message['messageId'];
            $saved[$id] ??= ['id' => $id, 'at' => date(DATE_ATOM)] + $message;

            return $saved;
        });
    }

    /** @return list<array<string, mixed>> newest first */
    public function saved(): array
    {
        return array_reverse(array_values($this->read('saved.json')));
    }

    public function forgetSaved(string $id): void
    {
        $this->update('saved.json', static function (array $saved) use ($id): array {
            unset($saved[$id]);

            return $saved;
        });
    }

    // --- the bot -------------------------------------------------------------------------------

    /** @return array<string, mixed> pid, startedAt, at, username, offset, error */
    public function bot(): array
    {
        return $this->read('bot.json');
    }

    /** @param array<string, mixed> $state merged over what is kept */
    public function botState(array $state): void
    {
        $this->update('bot.json', static fn (array $bot): array => $state + $bot);
    }

    /** Whether a bot process asked Telegram lately */
    public function botAlive(): bool
    {
        $bot = $this->bot();

        return ($bot['stoppedAt'] ?? null) === null && time() - (int) ($bot['at'] ?? 0) < self::BOT_ALIVE;
    }

    // --- asks ----------------------------------------------------------------------------------

    /** @return ?array<string, mixed> */
    public function ask(string $sessionId): ?array
    {
        return $this->read('asks/' . self::safe($sessionId) . '.json') ?: null;
    }

    /** @param callable(array<mixed>): ?array<mixed> $change */
    public function updateAsk(string $sessionId, callable $change): ?array
    {
        return $this->update('asks/' . self::safe($sessionId) . '.json', $change);
    }

    // ---- scenario buttons

    /**
     * Keeps a scenario button before its message is sent
     *
     * @param array<string, mixed> $hook scenario, label, data, session, runIn, setup, closeAfter, once
     * @return string its id, what the button sends (Buttons::RUN . id)
     */
    public function addHook(array $hook): string
    {
        $id = bin2hex(random_bytes(6));
        $this->update('hooks.json', static function (array $all) use ($id, $hook): array {
            $all['buttons'][$id] = $hook + ['at' => date('c'), 'used' => false];
            if (count($all['buttons']) > self::HOOKS_KEEP) {
                $all['buttons'] = array_slice($all['buttons'], -self::HOOKS_KEEP, null, true);
            }

            return $all + ['presses' => [], 'seq' => 0];
        });

        return $id;
    }

    /**
     * The message the buttons went with, once sent
     *
     * @param list<string> $ids
     */
    public function attachHooks(array $ids, string $chat, int $messageId): void
    {
        if ($ids === []) {
            return;
        }
        $this->update('hooks.json', static function (array $all) use ($ids, $chat, $messageId): array {
            foreach ($ids as $id) {
                if (isset($all['buttons'][$id])) {
                    $all['buttons'][$id] += ['chat' => $chat, 'messageId' => $messageId];
                }
            }

            return $all;
        });
    }

    /** @param list<string> $ids buttons of a message that was not sent: forgotten */
    public function forgetHooks(array $ids): void
    {
        if ($ids === []) {
            return;
        }
        $this->update('hooks.json', static function (array $all) use ($ids): array {
            foreach ($ids as $id) {
                unset($all['buttons'][$id]);
            }

            return $all;
        });
    }

    /** @return ?array<string, mixed> */
    public function hook(string $id): ?array
    {
        return $this->read('hooks.json')['buttons'][$id] ?? null;
    }

    /**
     * A press of a scenario button: queued for whoever runs scenarios. Null when the button is not known, or a once
     * one was pressed already
     *
     * @param array<string, mixed> $press chat, messageId, from, markup (the keyboard as it was)
     * @return ?array<string, mixed> the press queued
     */
    public function press(string $id, array $press): ?array
    {
        $queued = null;
        $this->update('hooks.json', static function (array $all) use ($id, $press, &$queued): array {
            $hook = $all['buttons'][$id] ?? null;
            if ($hook === null || ($hook['once'] ?? true) && ($hook['used'] ?? false)) {
                return $all;
            }
            $all['buttons'][$id]['used'] = true;
            $all['seq'] = (int) ($all['seq'] ?? 0) + 1;
            $queued = $press + [
                'id' => (string) $all['seq'],
                'hook' => $id,
                'at' => date('c'),
                'state' => self::PRESS_WAITING,
                'scenario' => (string) $hook['scenario'],
                'label' => (string) ($hook['label'] ?? ''),
                'data' => $hook['data'] ?? null,
                'session' => $hook['session'] ?? null,
                'runIn' => (string) ($hook['runIn'] ?? 'same-or-new'),
                'setup' => $hook['setup'] ?? null,
                'closeAfter' => (bool) ($hook['closeAfter'] ?? true),
                'once' => (bool) ($hook['once'] ?? true),
            ];
            $all['presses'][] = $queued;
            if (count($all['presses']) > self::PRESSES_KEEP) {
                $all['presses'] = array_slice($all['presses'], -self::PRESSES_KEEP);
            }

            return $all;
        });

        return $queued;
    }

    /**
     * The presses nobody has taken for $seconds, each once: the bot says so in their chat
     *
     * @return list<array<string, mixed>>
     */
    public function unclaimed(int $seconds): array
    {
        $found = [];
        $this->update('hooks.json', static function (array $all) use ($seconds, &$found): array {
            foreach ($all['presses'] ?? [] as $n => $press) {
                if ($press['state'] === self::PRESS_WAITING && !($press['reminded'] ?? false) && time() - (int) strtotime((string) $press['at']) >= $seconds) {
                    $all['presses'][$n]['reminded'] = true;
                    $found[] = $press;
                }
            }

            return $all;
        });

        return $found;
    }

    /** A waiting press is taken (to run its scenario): false when it is not waiting */
    public function takePress(string $id): bool
    {
        $taken = false;
        $this->update('hooks.json', static function (array $all) use ($id, &$taken): array {
            foreach ($all['presses'] ?? [] as $n => $press) {
                if ((string) $press['id'] === $id && $press['state'] === self::PRESS_WAITING) {
                    $all['presses'][$n]['state'] = self::PRESS_TAKEN;
                    $all['presses'][$n]['takenAt'] = date('c');
                    $taken = true;
                }
            }

            return $all;
        });

        return $taken;
    }

    /** @return list<array<string, mixed>> the presses, newest first */
    public function presses(): array
    {
        return array_reverse(array_values($this->read('hooks.json')['presses'] ?? []));
    }

    /**
     * How a press was handled: its scenario started, or it could not. A once button that failed
     * can be pressed again
     *
     * @param array<string, mixed> $how ok, message, run, runSession
     * @return ?array<string, mixed> the press, null: not known, or handled already
     */
    public function handlePress(string $id, array $how): ?array
    {
        $handled = null;
        $this->update('hooks.json', static function (array $all) use ($id, $how, &$handled): array {
            foreach ($all['presses'] ?? [] as $n => $press) {
                if ((string) $press['id'] !== $id || !in_array($press['state'], [self::PRESS_WAITING, self::PRESS_TAKEN], true)) {
                    continue;
                }
                $ok = (bool) ($how['ok'] ?? false);
                $press = ['state' => $ok ? self::PRESS_STARTED : self::PRESS_FAILED, 'handledAt' => date('c')]
                    + array_filter(['message' => $how['message'] ?? null, 'run' => $how['run'] ?? null, 'runSession' => $how['runSession'] ?? null], static fn ($v) => $v !== null && $v !== '')
                    + $press;
                $all['presses'][$n] = $press;
                if (!$ok && isset($all['buttons'][$press['hook']])) {
                    $all['buttons'][$press['hook']]['used'] = false;
                }
                $handled = $press;
                break;
            }

            return $all;
        });

        return $handled;
    }

    private function path(string $file): string
    {
        return $this->dir . '/' . $file;
    }

    private static function safe(string $name): string
    {
        return (string) preg_replace('/[^\w.-]/', '_', $name);
    }
}
