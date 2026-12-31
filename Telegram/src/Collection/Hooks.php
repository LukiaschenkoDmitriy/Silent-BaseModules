<?php declare(strict_types=1);

namespace Modules\Telegram\Collection;

use Modules\Telegram\Store;
use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;

/**
 * The presses of scenario buttons (Send a message, a button that runs a scenario), newest first:
 * waiting, taken (its scenario is being started), started or failed (Presses::handled()).
 */
#[AsCollection('telegram.hooks', label: 'Scenario buttons', itemLabel: 'Press')]
final class Hooks extends ModuleCollection
{
    public static function columns(): array
    {
        return [
            Column::date('at', 'Pressed'),
            Column::text('scenario', 'Scenario', searchable: true),
            Column::text('label', 'Button', searchable: true),
            Column::text('state', 'State'),
            Column::text('message', 'How it went'),
            Column::text('chat', 'Chat'),
            Column::text('from', 'By'),
            new Column('runIn', 'text', 'Run in', hidden: true),
            new Column('session', 'text', 'Sent from', hidden: true),
            new Column('runSession', 'text', 'Ran on', hidden: true),
            new Column('run', 'number', 'Run', hidden: true),
        ];
    }

    public function items(): iterable
    {
        foreach (Store::default()->presses() as $press) {
            yield [
                'id' => (string) $press['id'],
                'at' => strtotime((string) $press['at']),
                'scenario' => (string) $press['scenario'],
                'label' => (string) $press['label'],
                'state' => (string) $press['state'],
                'message' => (string) ($press['message'] ?? ''),
                'chat' => (string) $press['chat'],
                'from' => (string) ($press['from'] ?? ''),
                'messageId' => (int) ($press['messageId'] ?? 0),
                'data' => $press['data'] ?? null,
                'runIn' => (string) $press['runIn'],
                'setup' => $press['setup'] ?? null,
                'closeAfter' => (bool) $press['closeAfter'],
                'session' => $press['session'] ?? null,
                'runSession' => $press['runSession'] ?? null,
                'run' => $press['run'] ?? null,
            ];
        }
    }

}
