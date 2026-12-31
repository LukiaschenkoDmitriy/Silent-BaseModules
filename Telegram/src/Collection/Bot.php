<?php declare(strict_types=1);

namespace Modules\Telegram\Collection;

use Modules\Telegram\Store;
use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;

/**
 * The bot process (telegram:bot), one item: whether it runs (it asked Telegram lately), since when,
 * the last error, the scenario buttons pressed and not taken yet
 */
#[AsCollection('telegram.bot', label: 'Bot', itemLabel: 'Bot')]
final class Bot extends ModuleCollection
{
    public static function columns(): array
    {
        return [
            Column::badge('state', 'State'),
            Column::text('username', 'Bot'),
            Column::date('at', 'Last asked Telegram'),
            Column::date('startedAt', 'Started'),
            Column::number('pid', 'Process'),
            Column::number('waiting', 'Buttons waiting'),
            Column::text('error', 'Last error'),
        ];
    }

    /** runs | stopped | not answering | never ran */
    public static function state(Store $store): string
    {
        $bot = $store->bot();

        return match (true) {
            $bot === [] => 'never ran',
            ($bot['stoppedAt'] ?? null) !== null => 'stopped',
            $store->botAlive() => 'runs',
            default => 'not answering',
        };
    }

    public function items(): iterable
    {
        $store = Store::default();
        $bot = $store->bot();
        yield [
            'id' => 'bot',
            'state' => self::state($store),
            'username' => isset($bot['username']) ? '@' . $bot['username'] : null,
            'at' => isset($bot['at']) ? (int) $bot['at'] : null,
            'startedAt' => isset($bot['startedAt']) ? (strtotime((string) $bot['startedAt']) ?: null) : null,
            'pid' => isset($bot['pid']) ? (int) $bot['pid'] : null,
            'waiting' => count(array_filter($store->presses(), static fn (array $p): bool => $p['state'] === Store::PRESS_WAITING)),
            'error' => $bot['error'] ?? null,
        ];
    }
}
