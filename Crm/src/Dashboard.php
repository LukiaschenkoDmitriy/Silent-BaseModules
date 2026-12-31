<?php declare(strict_types=1);

namespace Modules\Crm;

/**
 * Cards of a module on the dashboard of the CRM (Adapter::dashboard()): data, the CRM draws them.
 *
 *   return Dashboard::make()
 *       ->stat('Telegram bot', 'Runs', description: '@my_bot', tone: 'success', icon: 'check');
 */
final class Dashboard
{
    /** @var list<array{type: string, label: string, value: string, description: ?string, tone: string, icon: ?string}> */
    private array $cards = [];

    public static function make(): self
    {
        return new self();
    }

    public function stat(string $label, string $value, ?string $description = null, string $tone = 'gray', ?string $icon = null): self
    {
        if (!in_array($tone, Ui::TONES, true)) {
            throw new \InvalidArgumentException(sprintf('Dashboard: no tone "%s" (%s)', $tone, implode(', ', Ui::TONES)));
        }
        if ($icon !== null && !in_array($icon, Ui::ICONS, true)) {
            throw new \InvalidArgumentException(sprintf('Dashboard: no icon "%s" (%s)', $icon, implode(', ', Ui::ICONS)));
        }
        $this->cards[] = ['type' => 'stat', 'label' => $label, 'value' => $value, 'description' => $description, 'tone' => $tone, 'icon' => $icon];

        return $this;
    }

    /** @return list<array{type: string, label: string, value: string, description: ?string, tone: string, icon: ?string}> */
    public function cards(): array
    {
        return $this->cards;
    }
}
