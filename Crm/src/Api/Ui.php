<?php declare(strict_types=1);

namespace Modules\Crm\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Modules\Api\Grid;
use Modules\Api\ModuleActionCatalog;
use Modules\Crm\Integrations;
use Silent\Core\ModuleAction\ActionDefinition;
use Symfony\Component\HttpFoundation\Request;

/**
 * What the actions of the modules show on the sessions now (Adapter::ui(), Ui::render()):
 * {sessionId: [elements]}, the own sessions of the project, or the one of ?session=. An action whose
 * Ui or status fails shows nothing
 */
#[AsEndpoint('/ui', summary: 'What the module actions show on the sessions now: {sessionId: [elements]}')]
final class Ui
{
    /** @return array<string, list<array<string, mixed>>> */
    public function __invoke(Request $request): array|\stdClass
    {
        $shown = [];
        foreach ((new Integrations())->all() as $adapter) {
            try {
                foreach ($adapter->ui() as $action => $ui) {
                    $shown[$action] = $ui;
                }
            } catch (\Throwable) {
                continue;
            }
        }
        $definitions = [];
        if ($shown !== []) {
            foreach (ModuleActionCatalog::all()->all() as $definition) {
                if (isset($shown[$definition->name])) {
                    $definitions[$definition->name] = $definition;
                }
            }
        }

        $one = $request->query->get('session');
        $ids = is_string($one) && $one !== ''
            ? [$one]
            : array_map(static fn ($info): string => $info->id(), array_values(array_filter(Grid::sessions(), static fn ($info): bool => Grid::mine($info))));
        $out = [];
        foreach ($ids as $id) {
            $out[$id] = self::forSession($id, $definitions, $shown);
        }

        return $out === [] ? new \stdClass() : $out;
    }

    /**
     * @param array<string, ActionDefinition> $definitions
     * @param array<string, \Modules\Crm\Ui> $uis
     * @return list<array<string, mixed>>
     */
    public static function forSession(string $id, array $definitions, array $uis, ?int $now = null): array
    {
        $elements = [];
        foreach ($definitions as $name => $definition) {
            try {
                foreach ($uis[$name]->render($definition, $definition->status($id), $now) as $element) {
                    $elements[] = $element;
                }
            } catch (\Throwable) {
                continue;
            }
        }

        return $elements;
    }
}
