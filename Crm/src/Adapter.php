<?php declare(strict_types=1);

namespace Modules\Crm;

/**
 * What a module is in the CRM, all of it optional: a module overrides what it has. Made with new and
 * no arguments, when the CRM asks; the module it belongs to is installed then.
 */
abstract class Adapter
{
    /**
     * What its actions show on a session: action name => Ui
     *
     * @return array<string, Ui>
     */
    public function ui(): array
    {
        return [];
    }

    /**
     * Its pages in the menu of the CRM: some of its settings, its collections
     *
     * @return list<Page>
     */
    public function pages(): array
    {
        return [];
    }

    /** Its cards on the dashboard: null, none */
    public function dashboard(): ?Dashboard
    {
        return null;
    }

    /**
     * Colours of badge columns of its collections: collection => column => value => tone (Ui::TONES)
     *
     * @return array<string, array<string, array<string, string>>>
     */
    public function tones(): array
    {
        return [];
    }

    /**
     * Icons of the operations of its collections: collection => operation => icon (Ui::ICONS)
     *
     * @return array<string, array<string, string>>
     */
    public function icons(): array
    {
        return [];
    }

    /**
     * Params of its actions that name a scenario of the CRM: action => paths of params (buttons.*.scenario:
     * the param scenario of each item of the list buttons). The CRM offers its scenarios there, and
     * knows what starts what
     *
     * @return array<string, list<string>>
     */
    public function scenarioParams(): array
    {
        return [];
    }

    /**
     * How a text of an action will look (a message as its chat shows it): HTML of a fixed few tags
     * (b, i, u, s, a, code, pre, blockquote, br, div class="buttons" with span class="button"), the
     * CRM keeps only those. Null: the CRM shows the text as it is
     *
     * @param array<string, mixed> $params the params as the form has them
     */
    public function preview(string $action, array $params): ?string
    {
        return null;
    }

    /**
     * The scenarios it asks the CRM to start now, the oldest first: only the waiting ones
     *
     * @return iterable<Trigger>
     */
    public function triggers(): iterable
    {
        return [];
    }

    /** The CRM takes it (id: as triggers() gave it): false when it is not waiting any more */
    public function take(string $id): bool
    {
        return false;
    }

    /** How it went: the scenario started (a run, on a session), or why not */
    public function finish(string $id, TriggerResult $result): void
    {
    }
}
