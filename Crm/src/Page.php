<?php declare(strict_types=1);

namespace Modules\Crm;

/**
 * A page of a module in the menu of the CRM (Adapter::pages()): what of the module is worth a place
 * of its own there, apart from Modules: some of its settings, its collections. The CRM draws it the
 * way it draws them on the page of the module; only the choice and the order are the module's.
 *
 *   Page::make('chats', 'Telegram chats')->icon('chat')->group('Telegram')
 *       ->settings(['allowedChats', 'defaultChat'], 'Who the bot talks to')
 *       ->collection('telegram.chats')
 */
final class Page
{
    /** Where it goes in the menu of the CRM, when it names no group of its own */
    public const GROUP = 'Modules';

    private string $icon = 'list';

    private ?string $group = null;

    private int $sort = 0;

    private ?string $description = null;

    /** @var list<array<string, mixed>> */
    private array $sections = [];

    private function __construct(public readonly string $id, public readonly string $label)
    {
        if (!preg_match('/^[a-z0-9][a-z0-9-]*$/', $id)) {
            throw new \InvalidArgumentException(sprintf('Page id "%s": lowercase letters, digits and -', $id));
        }
    }

    public static function make(string $id, string $label): self
    {
        return new self($id, $label);
    }

    /** An icon of Ui::ICONS */
    public function icon(string $icon): self
    {
        if (!in_array($icon, Ui::ICONS, true)) {
            throw new \InvalidArgumentException(sprintf('Page: no icon "%s" (%s)', $icon, implode(', ', Ui::ICONS)));
        }
        $this->icon = $icon;

        return $this;
    }

    /** The group of the menu it is in (the module's name, say); none: Modules */
    public function group(?string $group): self
    {
        $this->group = $group !== null && trim($group) !== '' ? trim($group) : null;

        return $this;
    }

    /** Its place in its group: the smaller first */
    public function sort(int $sort): self
    {
        $this->sort = $sort;

        return $this;
    }

    public function description(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /**
     * Settings of the module, by name (its settings class): a form that saves only them
     *
     * @param list<string> $fields
     */
    public function settings(array $fields, ?string $label = null, ?string $description = null): self
    {
        $fields = array_values(array_filter(array_map(static fn (mixed $f): string => trim((string) $f), $fields), static fn (string $f): bool => $f !== ''));
        if ($fields === []) {
            throw new \InvalidArgumentException('Page settings: name the settings it shows');
        }
        $this->sections[] = ['type' => 'settings', 'fields' => $fields, 'label' => $label, 'description' => $description];

        return $this;
    }

    /** A collection of the module, by name: its table with its operations */
    public function collection(string $name, ?string $label = null): self
    {
        $this->sections[] = ['type' => 'collection', 'name' => $name, 'label' => $label];

        return $this;
    }

    /** @return array<string, mixed> */
    public function toArray(string $module): array
    {
        if ($this->sections === []) {
            throw new \LogicException(sprintf('Page %s of %s: it shows nothing (settings(), collection())', $this->id, $module));
        }

        return [
            'module' => $module,
            'id' => $this->id,
            'label' => $this->label,
            'icon' => $this->icon,
            'group' => $this->group ?? self::GROUP,
            'sort' => $this->sort,
            'description' => $this->description,
            'sections' => $this->sections,
        ];
    }
}
