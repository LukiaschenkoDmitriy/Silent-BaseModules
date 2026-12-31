<?php declare(strict_types=1);

namespace Modules\Telegram;

use Silent\Core\Project;

/**
 * What the bot does with an update of Telegram: keeps the chat, logs the message, puts what an
 * allowed chat writes in the inbox (Ask and Wait for a press take it there), queues the presses of
 * scenario buttons for whoever runs scenarios and answers /start and /status.
 * A chat that is not allowed only learns its id; a blocked one gets no answer at all.
 *
 * The chat has no say over the sessions: it cannot list, look at or stop them. Only what a scenario
 * sent (a scenario button) makes something run.
 */
final class Bot
{
    private const HELP = <<<'TXT'
        /status — whether the bot runs
        The buttons under the messages of the scenarios do the rest.
        TXT;

    public function __construct(private readonly Messenger $messenger, private readonly Store $store) {}

    /** @param array<string, mixed> $update */
    public function handle(array $update): void
    {
        if (isset($update['callback_query'])) {
            $this->button((array) $update['callback_query']);
        } elseif (isset($update['message'])) {
            $this->message((array) $update['message']);
        }
    }

    /** @param array<string, mixed> $message */
    private function message(array $message): void
    {
        $chat = (array) ($message['chat'] ?? []);
        if (!isset($chat['id'])) {
            return;
        }
        $id = (string) $chat['id'];
        $kept = $this->store->seen($chat);
        $text = (string) ($message['text'] ?? $message['caption'] ?? '');
        $from = self::from((array) ($message['from'] ?? []));
        if ($kept['status'] === 'blocked') {
            return;
        }
        $this->store->log([
            'direction' => 'in',
            'chat' => $id,
            'chatTitle' => $kept['title'],
            'text' => $text,
            'messageId' => (int) ($message['message_id'] ?? 0),
            'photo' => isset($message['photo']),
            'from' => $from,
        ], Telegram::settings()->keepMessages);

        if (!Messenger::isAllowed($id)) {
            if ($kept['new'] || str_starts_with($text, '/start')) {
                $this->reply($id, "Hello! This chat is not allowed yet.\nIts id: $id\n\nAllow it: the collection Chats of the module Telegram, or Allowed chats in its settings (bin/silent module:settings Telegram).");
            }

            return;
        }

        $this->store->receive([
            'chat' => $id,
            'text' => $text,
            'messageId' => (int) ($message['message_id'] ?? 0),
            'replyTo' => isset($message['reply_to_message']['message_id']) ? (int) $message['reply_to_message']['message_id'] : null,
            'from' => $from,
            'button' => false,
        ]);
        if (str_starts_with($text, '/')) {
            $this->command($id, $text);
        }
    }

    /** @param array<string, mixed> $query */
    private function button(array $query): void
    {
        $message = (array) ($query['message'] ?? []);
        $chat = (string) ($message['chat']['id'] ?? '');
        $data = (string) ($query['data'] ?? '');
        if ($chat === '' || !Messenger::isAllowed($chat)) {
            $this->messenger->api()->answerCallback((string) $query['id'], 'This chat is not allowed');

            return;
        }
        $messageId = (int) ($message['message_id'] ?? 0);
        if ($data === Buttons::DELETE) {
            try {
                $this->messenger->api()->deleteMessage($chat, $messageId);
                $this->messenger->api()->answerCallback((string) $query['id']);
            } catch (BotApiException $e) {
                // older than 48 hours: Telegram keeps it
                $this->messenger->api()->answerCallback((string) $query['id'], 'Not deleted: ' . $e->getMessage());
            }

            return;
        }
        if ($data === Buttons::SAVE || $data === Buttons::SAVED) {
            $markup = (array) ($message['reply_markup'] ?? []);
            if ($data === Buttons::SAVE) {
                $this->store->save([
                    'chat' => $chat,
                    'chatTitle' => Store::title((array) ($message['chat'] ?? [])),
                    'messageId' => $messageId,
                    'text' => (string) ($message['text'] ?? $message['caption'] ?? ''),
                    'url' => Buttons::firstUrl($markup),
                    'photo' => isset($message['photo']),
                    'by' => self::from((array) ($query['from'] ?? [])),
                ]);
                $this->messenger->api()->editMarkup($chat, $messageId, Buttons::saved($markup));
            }
            $this->messenger->api()->answerCallback((string) $query['id'], $data === Buttons::SAVE ? '✓ Saved' : 'Already saved');

            return;
        }
        $from = self::from((array) ($query['from'] ?? []));
        if (str_starts_with($data, Buttons::RUN) || str_starts_with($data, Buttons::RAN)) {
            $this->run($query, $chat, $messageId, $data, $from);

            return;
        }
        if (str_starts_with($data, Buttons::OWN)) {
            $this->messenger->api()->answerCallback((string) $query['id'], 'This button is no longer known');

            return;
        }
        $label = Buttons::label((array) ($message['reply_markup'] ?? []), $data) ?? $data;
        $this->store->receive([
            'chat' => $chat,
            'text' => $data,
            'label' => $label,
            'messageId' => (int) ($message['message_id'] ?? 0),
            'replyTo' => null,
            'from' => $from,
            'button' => true,
        ]);
        $this->store->log(['direction' => 'in', 'chat' => $chat, 'chatTitle' => Store::title((array) ($message['chat'] ?? [])), 'text' => "[$label]", 'messageId' => (int) ($message['message_id'] ?? 0), 'photo' => false, 'from' => $from], Telegram::settings()->keepMessages);
        $this->messenger->api()->answerCallback((string) $query['id'], '✓ ' . mb_substr($label, 0, 180));
    }

    private function command(string $chat, string $text): void
    {
        $parts = preg_split('/\s+/', trim($text)) ?: [];
        $command = strtolower((string) preg_replace('/@.*$/', '', (string) array_shift($parts)));
        try {
            match ($command) {
                '/start', '/help' => $this->reply($chat, "Silent bot of this project. Chat id: $chat\n\n" . self::HELP),
                '/status' => $this->status($chat),
                default => $this->reply($chat, "No command $command.\n\n" . self::HELP),
            };
        } catch (\Throwable $e) {
            $this->reply($chat, "$command failed: " . $e->getMessage());
        }
    }

    private function status(string $chat): void
    {
        $waiting = count(array_filter($this->store->presses(), static fn (array $p): bool => $p['state'] === Store::PRESS_WAITING));
        $this->reply($chat, 'Bot: runs, project ' . basename(Project::dir()) . ($waiting > 0 ? "\nScenario buttons nobody has taken yet: $waiting" : ''));
    }

    /**
     * A scenario button: queued for whoever runs scenarios (Store::presses()).
     * A once one turns to ✓ at once, so a second press does nothing
     *
     * @param array<string, mixed> $query
     */
    private function run(array $query, string $chat, int $messageId, string $data, string $from): void
    {
        $api = $this->messenger->api();
        if (str_starts_with($data, Buttons::RAN)) {
            $api->answerCallback((string) $query['id'], 'Pressed already');

            return;
        }
        $id = substr($data, strlen(Buttons::RUN));
        $markup = (array) ($query['message']['reply_markup'] ?? []);
        $press = $this->store->press($id, ['chat' => $chat, 'messageId' => $messageId, 'from' => $from, 'markup' => $markup]);
        if ($press === null) {
            $api->answerCallback((string) $query['id'], $this->store->hook($id) === null ? 'This button is no longer known' : 'Pressed already');

            return;
        }
        $this->store->log(['direction' => 'in', 'chat' => $chat, 'chatTitle' => Store::title((array) ($query['message']['chat'] ?? [])), 'text' => "[{$press['label']} → scenario {$press['scenario']}]", 'messageId' => $messageId, 'photo' => false, 'from' => $from], Telegram::settings()->keepMessages);
        $api->answerCallback((string) $query['id'], "▶ {$press['scenario']}");
        if ($press['once']) {
            try {
                $api->editMarkup($chat, $messageId, $this->store->changeKeyboard($chat, $messageId, $markup, static fn (array $m): array => Buttons::change($m, $data, static fn (array $b): array => ['text' => '⏳ ' . $b['text'], 'callback_data' => Buttons::RAN . $id])));
            } catch (BotApiException) {
                // the message is gone, or too old: the press is queued all the same
            }
        }
    }

    /** A press of a scenario button nobody has taken: its chat learns why nothing happens */
    public function remind(): void
    {
        foreach ($this->store->unclaimed(20) as $press) {
            $this->reply((string) $press['chat'], sprintf(
                "⏳ %s: nothing has taken it yet. Its scenario starts when whatever runs the scenarios takes it (a press waits 10 minutes).",
                $press['label'] !== '' ? '«' . $press['label'] . '»' : 'The button',
            ));
        }
    }

    private function reply(string $chat, string $text): void
    {
        $this->messenger->send($chat, $text);
    }

    /** @param array<string, mixed> $from */
    private static function from(array $from): string
    {
        if (isset($from['username'])) {
            return '@' . $from['username'];
        }

        return trim(($from['first_name'] ?? '') . ' ' . ($from['last_name'] ?? ''));
    }
}
