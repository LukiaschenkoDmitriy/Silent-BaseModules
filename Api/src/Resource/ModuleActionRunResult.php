<?php declare(strict_types=1);

namespace Modules\Api\Resource;

/** How a run of an action went, and the page the session is on after it */
final class ModuleActionRunResult
{
    /** @param list<array{t: int, message: string}> $logs */
    public function __construct(
        public string $action,
        /** What it returned, as JSON */
        public mixed $result,
        /** What it logged: t is ms since its start */
        public array $logs,
        public ?string $pageUrl,
        public ?string $pageTitle,
        public int $durationMs,
    ) {}
}
