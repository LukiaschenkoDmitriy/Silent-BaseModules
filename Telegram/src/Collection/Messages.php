<?php declare(strict_types=1);

namespace Modules\Telegram\Collection;

use Modules\Telegram\Messenger;
use Modules\Telegram\Store;
use Modules\Telegram\Telegram;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;

/** The messages the bot sent and received, newest first (Keep messages of the settings) */
#[AsCollection('telegram.messages', label: 'Messages', itemLabel: 'Message')]
final class Messages extends ModuleCollection
{
    public static function columns(): array
    {
        return [
            Column::date('at', 'When'),
            Column::badge('direction', 'Way'),
            Column::text('chat', 'Chat', searchable: true),
            Column::text('text', searchable: true),
            Column::text('from'),
            Column::bool('photo', 'Screenshot'),
            new Column('session', hidden: true),
            new Column('chatId', 'text', 'Chat id', hidden: true),
        ];
    }

    public function items(): iterable
    {
        foreach (Store::default()->messages() as $message) {
            yield [
                'id' => (string) $message['id'],
                'at' => strtotime((string) $message['at']),
                'direction' => (string) $message['direction'],
                'chat' => (string) ($message['chatTitle'] ?? $message['chat']),
                'chatId' => (string) $message['chat'],
                'text' => (string) ($message['text'] ?? ''),
                'from' => $message['direction'] === 'out' ? 'bot' : (string) ($message['from'] ?? ''),
                'photo' => (bool) ($message['photo'] ?? false),
                'session' => $message['session'] ?? null,
                'messageId' => (int) ($message['messageId'] ?? 0),
            ];
        }
    }

    /** Writes a message through the bot */
    #[AsOperation(label: 'Send a message', params: SendParams::class, item: false)]
    public function send(?array $item, SendParams $params, ActionContext $context): array
    {
        $chat = Telegram::chat($params->chat);
        $sent = Messenger::default()->send($chat, $params->text);
        $context->log("sent to $chat: message " . (int) ($sent['message_id'] ?? 0));

        return ['messageId' => (int) ($sent['message_id'] ?? 0)];
    }

    /** Sends the text of the message again, to the same chat */
    #[AsOperation(label: 'Resend')]
    public function resend(array $item, ?object $params, ActionContext $context): void
    {
        if ($item['text'] === '') {
            throw new \RuntimeException('The message has no text to send again');
        }
        Messenger::default()->send($item['chatId'], $item['text']);
        $context->log("sent again to {$item['chat']}");
    }

    /** Deletes the message in Telegram too, when the bot sent it (Telegram allows it for 48 hours) */
    #[AsOperation(label: 'Delete in Telegram', danger: true, confirm: 'Delete this message in the chat {chat}? It cannot be undone.')]
    public function delete(array $item, ?object $params, ActionContext $context): void
    {
        if ($item['direction'] !== 'out' || $item['messageId'] <= 0) {
            throw new \RuntimeException('Only a message the bot sent can be deleted: Remove from the log forgets this one here');
        }
        Telegram::api()->deleteMessage($item['chatId'], $item['messageId']);
        Store::default()->forgetMessage($item['id']);
        $context->log("deleted message {$item['messageId']} in {$item['chat']}");
    }

    /** Forgets the message here only: it stays in the chat */
    #[AsOperation(label: 'Remove from the log')]
    public function forget(array $item, ?object $params, ActionContext $context): void
    {
        Store::default()->forgetMessage($item['id']);
        $context->log("removed message {$item['id']} from the log");
    }
}
