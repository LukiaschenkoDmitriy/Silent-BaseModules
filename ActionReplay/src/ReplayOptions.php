<?php declare(strict_types=1);

namespace Modules\ActionReplay;

final class ReplayOptions
{
    public function __construct(
        /** 2.0 plays twice as fast: every pause is halved */
        public float $speed = 1.0,
        /** Open the URL the recording started on first */
        public bool $openUrl = true,
        /** Resize the window so the viewport has the recorded size (coordinates are viewport pixels) */
        public bool $resize = true,
        /** When a recorded navigation did not happen within navigationTimeout, open its URL */
        public bool $forceNavigation = true,
        /** Seconds to wait for a recorded navigation */
        public float $navigationTimeout = 15.0,
        /** Actions per W3C request; the scheduler keeps the recorded timing between requests */
        public int $batchSize = 400,
        /** Send every recorded mouse sample even when chromedriver cannot keep up (the replay gets slower) */
        public bool $allMoves = false,
    ) {
        if ($this->speed <= 0) {
            throw new \InvalidArgumentException('speed must be greater than 0');
        }
    }

    /** @param array<string, mixed> $options Module params or a plain array: same names as the properties */
    public static function fromArray(array $options): self
    {
        $known = array_intersect_key($options, array_flip(['speed', 'openUrl', 'resize', 'forceNavigation', 'navigationTimeout', 'batchSize', 'allMoves']));

        return new self(...$known);
    }
}
