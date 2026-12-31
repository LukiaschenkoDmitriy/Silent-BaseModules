<?php declare(strict_types=1);

namespace Modules\Telegram;

/**
 * How a press of a scenario button went, told in its chat: started, the button turns to ✓ (a once
 * one); not, the chat learns why and the button can be pressed again. Whoever runs the scenarios says
 * it (the module Crm, by its adapter).
 */
final class Presses
{
    public function __construct(private readonly Store $store, private readonly ?BotApi $api = null) {}

    public static function default(): self
    {
        return new self(Store::default());
    }

    /**
     * @param ?callable(string): void $log
     * @return ?array<string, mixed> the press now; null: not known, or handled already
     */
    public function handled(string $id, bool $ok, ?string $message = null, ?int $run = null, ?string $session = null, ?callable $log = null): ?array
    {
        $press = $this->store->handlePress($id, ['ok' => $ok, 'message' => $message, 'run' => $run, 'runSession' => $session]);
        if ($press === null) {
            return null;
        }
        $api = $this->api ?? Telegram::api();
        $chat = (string) $press['chat'];
        $messageId = (int) $press['messageId'];
        $markup = (array) ($press['markup'] ?? []);
        $data = Buttons::RUN . $press['hook'];
        $ran = Buttons::RAN . $press['hook'];
        // its label as it was pressed; the keyboard as it is now (other buttons of the message keep their marks)
        $label = Buttons::label($markup, $data) ?? (string) ($press['label'] ?? '');
        $mark = static fn (array $button): callable => static fn (array $m): array => Buttons::change(Buttons::change($m, $data, static fn (): array => $button), $ran, static fn (): array => $button);
        try {
            if ($ok && $press['once']) {
                $api->editMarkup($chat, $messageId, $this->store->changeKeyboard($chat, $messageId, $markup, $mark(['text' => '✓ ' . $label, 'callback_data' => $ran])));
            } elseif (!$ok) {
                if ($press['once'] && $markup !== []) {
                    // as it was: it can be pressed again
                    $api->editMarkup($chat, $messageId, $this->store->changeKeyboard($chat, $messageId, $markup, $mark(['text' => $label, 'callback_data' => $data])));
                }
                $api->call('sendMessage', [
                    'chat_id' => $chat,
                    'text' => "✗ {$press['scenario']} did not start: " . ($message ?? 'it could not run'),
                    'reply_parameters' => ['message_id' => $messageId, 'allow_sending_without_reply' => true],
                ]);
            }
        } catch (BotApiException $e) {
            $log !== null && $log('Telegram: ' . $e->getMessage());
        }

        return $press;
    }
}
