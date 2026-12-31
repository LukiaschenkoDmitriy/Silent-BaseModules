<?php declare(strict_types=1);

namespace Modules\Crm;

/** How the CRM handled a trigger: the scenario started (its run, its session), or why not */
final class TriggerResult
{
    public function __construct(
        public readonly bool $ok,
        public readonly string $message = '',
        public readonly ?int $run = null,
        public readonly ?string $session = null,
    ) {}

    /** @param array<string, mixed> $body {ok, message, run, session} */
    public static function from(array $body): self
    {
        if (!is_bool($body['ok'] ?? null)) {
            throw new \InvalidArgumentException('ok: true (it started) or false');
        }

        return new self(
            $body['ok'],
            (string) ($body['message'] ?? ''),
            isset($body['run']) && is_numeric($body['run']) ? (int) $body['run'] : null,
            isset($body['session']) && is_string($body['session']) && $body['session'] !== '' ? $body['session'] : null,
        );
    }
}
