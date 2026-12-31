<?php declare(strict_types=1);

namespace Modules\Crm\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Modules\Crm\Integrations;
use Modules\Crm\Ui;

/**
 * How the CRM shows what the modules describe (Adapter::tones(), icons(), scenarioParams()):
 * {collections: {name: {tones: {column: {value: tone}}, icons: {operation: icon}}},
 *  actions: {name: {scenarioParams: [path]}}, pages: [Page]}. A tone or icon out of Ui::TONES / ICONS
 * is left out; a page that is wrong is left out
 */
#[AsEndpoint('/presentation', summary: 'Colours and icons of the collections, params that name a scenario, pages of the modules')]
final class Presentation
{
    /** @return array{collections: array<string, mixed>|\stdClass, actions: array<string, mixed>|\stdClass, pages: list<array<string, mixed>>} */
    public function __invoke(): array
    {
        $collections = [];
        $actions = [];
        $pages = [];
        foreach ((new Integrations())->all() as $module => $adapter) {
            try {
                foreach ($adapter->pages() as $page) {
                    $pages[] = $page->toArray($module);
                }
            } catch (\Throwable) {
                // a page that is wrong: the others still
            }
            try {
                foreach ($adapter->tones() as $collection => $columns) {
                    foreach ($columns as $column => $values) {
                        $collections[$collection]['tones'][$column] = array_filter($values, static fn (mixed $t): bool => in_array($t, Ui::TONES, true));
                    }
                }
                foreach ($adapter->icons() as $collection => $operations) {
                    $collections[$collection]['icons'] = array_filter($operations, static fn (mixed $i): bool => in_array($i, Ui::ICONS, true));
                }
                foreach ($adapter->scenarioParams() as $action => $paths) {
                    $actions[$action]['scenarioParams'] = array_values(array_map('strval', $paths));
                }
            } catch (\Throwable) {
                continue;
            }
        }

        usort($pages, static fn (array $a, array $b): int => [$a['group'], $a['sort'], $a['label']] <=> [$b['group'], $b['sort'], $b['label']]);

        return ['collections' => $collections === [] ? new \stdClass() : $collections, 'actions' => $actions === [] ? new \stdClass() : $actions, 'pages' => $pages];
    }
}
