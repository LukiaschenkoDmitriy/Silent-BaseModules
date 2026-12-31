<?php declare(strict_types=1);

namespace Modules\Crm\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Modules\Crm\Integrations;

/**
 * The cards of the installed modules for the dashboard (Adapter::dashboard()), module by module:
 * [{module, cards: [{type: stat, label, value, description, tone, icon}]}]. A module whose cards fail
 * gives one card that says so, the others still show
 */
#[AsEndpoint('/dashboard', summary: 'Cards of the modules for the dashboard of the CRM')]
final class Dashboard
{
    /** @return list<array{module: string, cards: list<array<string, mixed>>}> */
    public function __invoke(): array
    {
        $integrations = new Integrations();
        $out = [];
        foreach ($integrations->all() as $module => $adapter) {
            try {
                $cards = $adapter->dashboard()?->cards() ?? [];
            } catch (\Throwable $e) {
                $cards = [self::error($module, $e->getMessage())];
            }
            if ($cards !== []) {
                $out[] = ['module' => $module, 'cards' => $cards];
            }
        }
        foreach ($integrations->errors() as $module => $error) {
            $out[] = ['module' => $module, 'cards' => [self::error($module, $error)]];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    private static function error(string $module, string $message): array
    {
        return ['type' => 'stat', 'label' => $module, 'value' => 'Error', 'description' => $message, 'tone' => 'danger', 'icon' => 'warning'];
    }
}
