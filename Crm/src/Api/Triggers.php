<?php declare(strict_types=1);

namespace Modules\Crm\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Modules\Crm\Integrations;
use Modules\Crm\Trigger;

/**
 * The scenarios the modules ask the CRM to start, the oldest first (Adapter::triggers()): [{id
 * (module:id), source, scenario, at, label, data, meta, session: {policy, from, setup, close}}]
 */
#[AsEndpoint('/triggers', summary: 'Scenarios the modules ask the CRM to start')]
final class Triggers
{
    /** @return list<array<string, mixed>> */
    public function __invoke(): array
    {
        $all = [];
        foreach ((new Integrations())->all() as $module => $adapter) {
            try {
                foreach ($adapter->triggers() as $trigger) {
                    if ($trigger instanceof Trigger) {
                        $all[] = $trigger->toArray($module);
                    }
                }
            } catch (\Throwable) {
                continue;
            }
        }
        usort($all, static fn (array $a, array $b): int => $a['at'] <=> $b['at']);

        return $all;
    }

    /**
     * module:id → [adapter, id]
     *
     * @return array{0: \Modules\Crm\Adapter, 1: string}
     */
    public static function owner(string $id): array
    {
        $parts = explode(':', $id, 2);
        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            throw new \InvalidArgumentException("No trigger \"$id\": module:id");
        }
        $adapter = (new Integrations())->get($parts[0])
            ?? throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException("No module {$parts[0]} with triggers");

        return [$adapter, $parts[1]];
    }
}
