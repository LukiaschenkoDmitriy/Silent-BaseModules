<?php declare(strict_types=1);

namespace Modules\Telegram\Collection;

use Modules\Telegram\Messenger;
use Modules\Telegram\Store;
use Modules\Telegram\Telegram;
use Silent\Core\Module\ModuleSettings;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;

/**
 * The chats that wrote to the bot, and those allowed in the settings: a new chat is pending until
 * allowed (its messages do not reach Ask, its commands get no answer); a blocked one is not answered at all
 */
#[AsCollection('telegram.chats', label: 'Chats', itemLabel: 'Chat')]
final class Chats extends ModuleCollection
{
    public static function columns(): array
    {
        return [
            Column::text('title', 'Chat', searchable: true),
            Column::text('id', 'Chat id', searchable: true),
            Column::badge('status'),
            Column::bool('default', 'Default'),
            Column::text('type'),
            new Column('username', hidden: true),
            Column::date('lastSeen', 'Last message'),
            new Column('firstSeen', 'date', hidden: true),
        ];
    }

    public function items(): iterable
    {
        $chats = Store::default()->chats();
        $allowed = Messenger::allowed();
        foreach ($allowed as $id) {
            $chats[$id] ??= ['id' => $id, 'title' => $id, 'type' => '?', 'status' => 'allowed'];
        }
        $default = trim((string) Telegram::settings()->defaultChat);
        foreach ($chats as $id => $chat) {
            $id = (string) $id;
            yield [
                'id' => $id,
                'title' => (string) ($chat['title'] ?? $id),
                'status' => in_array($id, $allowed, true) ? 'allowed' : (($chat['status'] ?? 'pending') === 'blocked' ? 'blocked' : 'pending'),
                'default' => $id === $default,
                'type' => (string) ($chat['type'] ?? '?'),
                'username' => isset($chat['username']) ? '@' . $chat['username'] : null,
                'lastSeen' => isset($chat['lastSeen']) ? strtotime((string) $chat['lastSeen']) : null,
                'firstSeen' => isset($chat['firstSeen']) ? strtotime((string) $chat['firstSeen']) : null,
            ];
        }
    }

    /** @return array<string, string> the allowed chats: id => title, for a Chat param */
    public static function choices(): array
    {
        $chats = Store::default()->chats();
        $choices = [];
        foreach (Messenger::allowed() as $id) {
            $choices[$id] = isset($chats[$id]['title']) && $chats[$id]['title'] !== $id ? "{$chats[$id]['title']} ($id)" : $id;
        }

        return $choices;
    }

    /** The bot listens to the chat and answers it (Allowed chats of the settings) */
    #[AsOperation(label: 'Allow')]
    public function allow(array $item, ?object $params, ActionContext $context): void
    {
        $allowed = Messenger::allowed();
        if (!in_array($item['id'], $allowed, true)) {
            $allowed[] = $item['id'];
            ModuleSettings::save(Telegram::class, ['allowedChats' => $allowed]);
        }
        Store::default()->setChatStatus($item['id'], 'pending'); // not blocked any more
        $context->log("allowed {$item['title']} ({$item['id']})");
    }

    /** The bot no longer answers the chat, nor tells it its id */
    #[AsOperation(label: 'Block', danger: true, confirm: 'Block {title}? The bot will not answer it any more.')]
    public function block(array $item, ?object $params, ActionContext $context): void
    {
        $this->disallow($item['id']);
        Store::default()->setChatStatus($item['id'], 'blocked');
        $context->log("blocked {$item['title']} ({$item['id']})");
    }

    /** Messages of steps that give no chat go here */
    #[AsOperation(label: 'Make default')]
    public function makeDefault(array $item, ?object $params, ActionContext $context): void
    {
        ModuleSettings::save(Telegram::class, ['defaultChat' => $item['id']]);
        $context->log("default chat: {$item['title']} ({$item['id']})");
    }

    /** Writes to the chat, to check the bot reaches it */
    #[AsOperation(label: 'Send a message', params: TextParams::class)]
    public function send(array $item, TextParams $params, ActionContext $context): array
    {
        $sent = Messenger::default()->send($item['id'], $params->text);
        $context->log("sent to {$item['title']}: message " . (int) ($sent['message_id'] ?? 0));

        return ['messageId' => (int) ($sent['message_id'] ?? 0)];
    }

    /** Forgets the chat (and no longer allows it); it comes back as pending when it writes again */
    #[AsOperation(label: 'Forget', danger: true, confirm: 'Forget {title}? It is no longer allowed.')]
    public function forget(array $item, ?object $params, ActionContext $context): void
    {
        $this->disallow($item['id']);
        Store::default()->forgetChat($item['id']);
        $context->log("forgot {$item['title']} ({$item['id']})");
    }

    private function disallow(string $id): void
    {
        $settings = Telegram::settings();
        $changes = [];
        if (in_array($id, Messenger::allowed(), true)) {
            $changes['allowedChats'] = array_values(array_diff(Messenger::allowed(), [$id]));
        }
        if (trim((string) $settings->defaultChat) === $id) {
            $changes['defaultChat'] = null;
        }
        if ($changes !== []) {
            ModuleSettings::save(Telegram::class, $changes);
        }
    }
}
