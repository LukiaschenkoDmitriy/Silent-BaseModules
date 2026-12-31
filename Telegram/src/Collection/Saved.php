<?php declare(strict_types=1);

namespace Modules\Telegram\Collection;

use Modules\Telegram\Store;
use Modules\Telegram\Telegram;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;

/** The messages saved in Telegram by their Save button (Send a message, Buttons: Save → save), newest first */
#[AsCollection('telegram.saved', label: 'Saved', itemLabel: 'Saved message')]
final class Saved extends ModuleCollection
{
    public static function columns(): array
    {
        return [
            Column::date('at', 'Saved'),
            Column::text('text', searchable: true),
            Column::url('url', 'Link'),
            Column::text('chat', 'Chat', searchable: true),
            Column::text('by', 'By'),
            Column::bool('photo', 'Picture'),
            new Column('messageId', 'number', 'Message', hidden: true),
        ];
    }

    public function items(): iterable
    {
        foreach (Store::default()->saved() as $saved) {
            yield [
                'id' => (string) $saved['id'],
                'at' => strtotime((string) $saved['at']),
                'text' => (string) ($saved['text'] ?? ''),
                'url' => $saved['url'] ?? null,
                'chat' => (string) ($saved['chatTitle'] ?? $saved['chat']),
                'chatId' => (string) $saved['chat'],
                'by' => (string) ($saved['by'] ?? ''),
                'photo' => (bool) ($saved['photo'] ?? false),
                'messageId' => (int) ($saved['messageId'] ?? 0),
            ];
        }
    }

    /** Takes it out of Saved: the message stays in the chat */
    #[AsOperation(label: 'Remove')]
    public function remove(array $item, ?object $params, ActionContext $context): void
    {
        Store::default()->forgetSaved($item['id']);
        $context->log("removed {$item['id']} from Saved");
    }

    /** Deletes the message in the chat too (Telegram allows it for 48 hours), and takes it out of Saved */
    #[AsOperation(label: 'Delete in Telegram', danger: true, confirm: 'Delete this message in the chat {chat}? It cannot be undone.')]
    public function delete(array $item, ?object $params, ActionContext $context): void
    {
        Telegram::api()->deleteMessage($item['chatId'], $item['messageId']);
        Store::default()->forgetSaved($item['id']);
        $context->log("deleted message {$item['messageId']} in {$item['chat']}");
    }
}
