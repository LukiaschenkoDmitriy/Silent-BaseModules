<?php declare(strict_types=1);

namespace Modules\ActionReplay;

use Modules\ActionReplay\Action\PlayRecording;
use Modules\ActionReplay\Action\PlayRecordingParams;
use Modules\ActionReplay\Collection\NameParams;
use Modules\ActionReplay\Collection\ReplayInSessionParams;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleCollection\AsCollection;
use Silent\Core\ModuleCollection\AsOperation;
use Silent\Core\ModuleCollection\Column;
use Silent\Core\ModuleCollection\ModuleCollection;

/** The recordings of var/action-replay: what each holds, and rename, duplicate, delete, replay */
#[AsCollection('action-replay.recordings', label: 'Recordings', itemLabel: 'Recording')]
final class Recordings extends ModuleCollection
{
    public static function columns(): array
    {
        return [
            Column::text('name', searchable: true),
            Column::url('url', 'Start URL'),
            Column::duration('duration'),
            Column::number('moves'),
            Column::number('clicks'),
            Column::number('keys'),
            new Column('events', 'number', hidden: true),
            Column::text('viewport'),
            new Column('browser', hidden: true),
            Column::size('size'),
            Column::date('recordedAt', 'Recorded'),
            new Column('modified', 'date', hidden: true),
        ];
    }

    public function items(): iterable
    {
        $store = RecordingStore::default();
        foreach ($store->files() as $file) {
            $item = self::describe($store, $file);
            if ($item !== null) {
                yield $item;
            }
        }
    }

    public function item(string $id): ?array
    {
        $store = RecordingStore::default();
        $file = $store->path(RecordingStore::checkName($id));

        return is_file($file) ? self::describe($store, $file) : null;
    }

    /** Gives the recording another name (its file too) */
    #[AsOperation(label: 'Rename', params: NameParams::class)]
    public function rename(array $item, NameParams $params, ActionContext $context): array
    {
        RecordingStore::default()->rename($item['id'], $params->name, $params->overwrite);
        $context->log("renamed {$item['id']} to {$params->name}");

        return ['id' => $params->name];
    }

    /** A copy of the recording under another name */
    #[AsOperation(label: 'Duplicate', params: NameParams::class)]
    public function duplicate(array $item, NameParams $params, ActionContext $context): array
    {
        RecordingStore::default()->copy($item['id'], $params->name, $params->overwrite);
        $context->log("copied {$item['id']} to {$params->name}");

        return ['id' => $params->name];
    }

    /** Deletes the file of the recording: it cannot be undone */
    #[AsOperation(label: 'Delete', danger: true, confirm: 'Delete the recording {name}? It cannot be undone.')]
    public function delete(array $item, ?object $params, ActionContext $context): void
    {
        RecordingStore::default()->delete($item['id']);
        $context->log("deleted {$item['id']}");
    }

    /** Plays the recording in an open session, in the background (like Replay a recording) */
    #[AsOperation(label: 'Replay in session', params: ReplayInSessionParams::class)]
    public function replay(array $item, ReplayInSessionParams $params, ActionContext $context): array
    {
        $play = new PlayRecordingParams(recording: $item['id'], speed: $params->speed, openUrl: $params->openUrl);

        return PlayRecording::start($params->session, $play, $context);
    }

    /** @return ?array<string, mixed> */
    private static function describe(RecordingStore $store, string $file): ?array
    {
        try {
            $recording = $store->load($file);
        } catch (\InvalidArgumentException) {
            return null; // not a recording
        }
        $stats = $recording->stats();
        $viewport = $recording->viewport();

        return [
            'id' => basename($file, '.json'),
            'name' => basename($file, '.json'),
            'url' => $recording->url(),
            'duration' => (int) round($recording->duration()),
            'moves' => $stats['move'] ?? 0,
            'clicks' => $stats['down'] ?? 0,
            'keys' => ($stats['keydown'] ?? 0) + ($stats['text'] ?? 0),
            'events' => count($recording->events),
            'viewport' => $viewport !== null ? "{$viewport['width']}×{$viewport['height']}" : null,
            'browser' => $recording->meta['browser'] ?? null,
            'size' => (int) filesize($file),
            'recordedAt' => $recording->meta['recordedAt'] ?? null,
            'modified' => (int) filemtime($file),
        ];
    }
}
