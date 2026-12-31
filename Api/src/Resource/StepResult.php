<?php declare(strict_types=1);

namespace Modules\Api\Resource;

/** What an action answers: its result and the page the session is on after it */
final class StepResult
{
    public function __construct(
        /** category.action */
        public string $action,
        /** What the action returns (null for most actions: click, navigate, ...) */
        public mixed $result,
        /** Url of the current window after the action (null without one) */
        public ?string $pageUrl,
        public ?string $pageTitle,
        public int $durationMs,
    ) {}
}
