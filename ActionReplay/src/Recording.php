<?php declare(strict_types=1);

namespace Modules\ActionReplay;

/**
 * A recorded sequence of input, stored as JSON (var/action-replay/<name>.json).
 *
 * Every event has "t", milliseconds from the start of the recording, and "type":
 *   move      x, y                    mouse position in viewport CSS pixels (top-level page)
 *   down/up   x, y, button            0 left, 1 middle, 2 right, 3 back, 4 forward
 *   wheel     x, y, dx, dy            wheel deltas in pixels
 *   keydown   key, code [repeat, ime, paste]
 *   keyup     key, code [ime, paste]
 *   text      text, source            text typed with an IME or pasted: replayed with Input.insertText
 *   navigate  url, sameDocument       the top-level page changed
 *   scroll    x, y                    scroll position of the page, for reference only
 *   viewport  width, height, outerWidth, outerHeight, dpr
 * Events from frames carry "frame" (depth); their coordinates are already relative to the top page.
 */
final class Recording
{
    public const VERSION = 1;

    /**
     * @param list<array<string, mixed>> $events
     * @param array<string, mixed> $meta url, recordedAt, browser, viewport, ...
     */
    public function __construct(
        public string $name,
        public array $events,
        public array $meta = [],
    ) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data, string $name): self
    {
        if (($data['version'] ?? null) !== self::VERSION || !is_array($data['events'] ?? null)) {
            throw new \InvalidArgumentException("Recording \"$name\" is not an ActionReplay recording (version " . self::VERSION . ')');
        }

        $events = $data['events'];
        unset($data['events'], $data['version']);

        return new self((string) ($data['name'] ?? $name), $events, $data);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['version' => self::VERSION, 'name' => $this->name] + $this->meta + [
            'duration' => $this->duration(),
            'stats' => $this->stats(),
            'events' => $this->events,
        ];
    }

    public function url(): ?string
    {
        return $this->meta['url'] ?? null;
    }

    /** @return array{width: int, height: int, outerWidth?: int, outerHeight?: int, dpr?: float}|null */
    public function viewport(): ?array
    {
        return $this->meta['viewport'] ?? null;
    }

    /** Milliseconds */
    public function duration(): float
    {
        return $this->events === [] ? 0.0 : (float) $this->events[array_key_last($this->events)]['t'];
    }

    /** @return array<string, int> number of events per type */
    public function stats(): array
    {
        $stats = [];
        foreach ($this->events as $event) {
            $stats[$event['type']] = ($stats[$event['type']] ?? 0) + 1;
        }
        ksort($stats);

        return $stats;
    }
}
