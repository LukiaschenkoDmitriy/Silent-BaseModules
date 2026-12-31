<?php declare(strict_types=1);

namespace Modules\Telegram;

/**
 * Buttons under a message. Send a message gives them as cards (ButtonParams: markup()); written as
 * lines, the older shape (parse(), cardsOf()): a line is a row, " | " puts buttons side by side.
 *
 *   Open → https://www.olx.pl/d/oferta/...     a link: opens the page
 *   Save → save                                 keeps the message in Saved, the button turns to ✓ Saved
 *   Not interested → delete                     the bot deletes its message
 *   Open → {{ item.href }} | Not interested → delete
 *   Reply → scenario:OLXReply                   that scenario runs (by name, or #id)
 *   Yes → press | No → press                    Wait for a press takes which one was pressed
 *
 * "->", "=>" and "⇒" work as "→". A link whose address is empty (a template that gave nothing) is left out;
 * save, delete, scenario and press need the bot to run (telegram:bot): it is the one that gets the press,
 * and a scenario, something that runs scenarios too (with the module Crm: the CRM).
 */
final class Buttons
{
    /** Data of the buttons the bot handles itself (not answers of an Ask) */
    public const OWN = 'silent:';
    public const DELETE = self::OWN . 'del';
    public const SAVE = self::OWN . 'save';
    public const SAVED = self::OWN . 'saved';
    /** A scenario button: RUN<id of the hook> */
    public const RUN = self::OWN . 'run:';
    /** A scenario button pressed already (a once one) */
    public const RAN = self::OWN . 'ran:';

    /**
     * @param ?callable(string $scenario, string $label): string $hook keeps a scenario button, gives its id
     *     (null: only to check the lines)
     * @return array{inline_keyboard: list<list<array<string, string>>>}|null null: no button
     * @throws \InvalidArgumentException a line that is not a button
     */
    public static function parse(string $lines, ?callable $hook = null): ?array
    {
        $rows = [];
        foreach (preg_split('/\R/', $lines) ?: [] as $n => $line) {
            if (trim($line) === '') {
                continue;
            }
            $row = [];
            foreach (explode(' | ', $line) as $button) {
                $button = trim($button);
                if ($button === '') {
                    continue;
                }
                $parsed = self::button($button, $n + 1, $hook);
                if ($parsed !== null) {
                    $row[] = $parsed;
                }
            }
            if ($row !== []) {
                $rows[] = $row;
            }
        }
        $rows = self::distinct($rows);

        return $rows === [] ? null : ['inline_keyboard' => $rows];
    }

    /** @return ?array<string, string> null: a link with no address */
    private static function button(string $button, int $line, ?callable $hook): ?array
    {
        $parts = preg_split('/\s*(?:→|⇒|->|=>)\s*/u', $button, 2) ?: [];
        if (count($parts) !== 2 || trim($parts[0]) === '') {
            throw new \InvalidArgumentException(sprintf('buttons, line %d: "%s" is not a button: write Label → https://… (a link), Label → save, Label → delete, Label → scenario:Name or Label → press', $line, $button));
        }
        [$label, $target] = [trim($parts[0]), trim($parts[1])];
        if (preg_match('/^scenario:\s*(.*)$/i', $target, $m)) {
            $scenario = trim($m[1]);
            if ($scenario === '') {
                throw new \InvalidArgumentException(sprintf('buttons, line %d: scenario: give its name (scenario:OLXReply) or its id (scenario:#44)', $line));
            }

            return ['text' => $label, 'callback_data' => self::RUN . ($hook !== null ? $hook($scenario, $label) : 'check')];
        }

        return match (strtolower($target)) {
            'delete' => ['text' => $label, 'callback_data' => self::DELETE],
            'save' => ['text' => $label, 'callback_data' => self::SAVE],
            // the label is what Wait for a press gives; Telegram takes 64 bytes of it
            'press' => ['text' => $label, 'callback_data' => self::pressData($label)],
            '' => null, // a link that came out empty
            default => preg_match('~^(https?|tg)://\S+$~i', $target)
                ? ['text' => $label, 'url' => $target]
                : throw new \InvalidArgumentException(sprintf('buttons, line %d: "%s" is not a link (https://…), save, delete, scenario:Name or press', $line, $target)),
        };
    }

    /** What a press button sends: its label, in the 64 bytes Telegram allows, never taken for a button of the bot */
    public static function pressData(string $label): string
    {
        $data = mb_strcut($label, 0, 64, 'UTF-8');

        return str_starts_with($data, self::OWN) ? mb_strcut('_' . $label, 0, 64, 'UTF-8') : $data;
    }

    /**
     * Whether the keyboard has a press button
     *
     * @param ?array<string, mixed> $markup
     */
    public static function hasPress(?array $markup): bool
    {
        foreach ($markup['inline_keyboard'] ?? [] as $row) {
            foreach ($row as $button) {
                if (isset($button['callback_data']) && !str_starts_with((string) $button['callback_data'], self::OWN)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The keyboard with the button of $data changed by $change
     *
     * @param array<string, mixed> $markup
     * @param callable(array<string, string>): array<string, string> $change
     * @return array<string, mixed>
     */
    public static function change(array $markup, string $data, callable $change): array
    {
        foreach ($markup['inline_keyboard'] ?? [] as $r => $row) {
            foreach ($row as $b => $button) {
                if (($button['callback_data'] ?? null) === $data) {
                    $markup['inline_keyboard'][$r][$b] = $change($button);
                }
            }
        }

        return $markup;
    }

    /**
     * The label of the button that sends $data
     *
     * @param ?array<string, mixed> $markup
     */
    public static function label(?array $markup, string $data): ?string
    {
        foreach ($markup['inline_keyboard'] ?? [] as $row) {
            foreach ($row as $button) {
                if (($button['callback_data'] ?? null) === $data) {
                    return (string) $button['text'];
                }
            }
        }

        return null;
    }

    /**
     * The keyboard of the button cards of Send a message: a card with New row starts a row, the others
     * go next to the one before. A link with no address (a template that gave nothing) is left out.
     *
     * @param list<\Modules\Telegram\Action\ButtonParams> $cards
     * @param ?callable(\Modules\Telegram\Action\ButtonParams): string $hook keeps a scenario button, gives its id
     * @return array{inline_keyboard: list<list<array<string, string>>>}|null null: no button
     */
    public static function markup(array $cards, ?callable $hook = null): ?array
    {
        $rows = [];
        $row = [];
        foreach ($cards as $card) {
            $label = trim($card->label);
            $button = match ($card->does) {
                \Modules\Telegram\Action\ButtonAction::Link => trim((string) $card->link) === '' ? null : ['text' => $label, 'url' => trim((string) $card->link)],
                \Modules\Telegram\Action\ButtonAction::Scenario => ['text' => $label, 'callback_data' => self::RUN . ($hook !== null ? $hook($card) : 'check')],
                \Modules\Telegram\Action\ButtonAction::Save => ['text' => $label, 'callback_data' => self::SAVE],
                \Modules\Telegram\Action\ButtonAction::Delete => ['text' => $label, 'callback_data' => self::DELETE],
                \Modules\Telegram\Action\ButtonAction::Answer => ['text' => $label, 'callback_data' => self::pressData($label)],
            };
            if ($button === null) {
                continue;
            }
            if ($card->newRow && $row !== []) {
                $rows[] = $row;
                $row = [];
            }
            $row[] = $button;
        }
        if ($row !== []) {
            $rows[] = $row;
        }
        $rows = self::distinct($rows);

        return $rows === [] ? null : ['inline_keyboard' => $rows];
    }

    /**
     * Each press button sends data of its own. Telegram takes 64 bytes: two long labels that start the
     * same (about 32 Cyrillic letters) would send the same, and the press be taken for the other one;
     * such a label sends its start and ~n (its place). Buttons::label() gives the whole label back.
     *
     * @param list<list<array<string, string>>> $rows
     * @return list<list<array<string, string>>>
     */
    public static function distinct(array $rows): array
    {
        $n = 0;
        $seen = [];
        foreach ($rows as $r => $row) {
            foreach ($row as $b => $button) {
                $n++;
                $data = $button['callback_data'] ?? null;
                if ($data === null || str_starts_with($data, self::OWN)) {
                    continue;
                }
                $text = (string) $button['text'];
                // its whole label, and no other label sends it: as it is
                if ($data !== $text || isset($seen[$data]) && $seen[$data] !== $text) {
                    $data = rtrim(mb_strcut(str_starts_with($text, self::OWN) ? '_' . $text : $text, 0, 64 - strlen("~$n"), 'UTF-8')) . "~$n";
                }
                $seen[$data] = $text;
                $rows[$r][$b]['callback_data'] = $data;
            }
        }

        return $rows;
    }

    /**
     * Buttons written as lines (the old shape) as cards: what SendParams::upgrade() makes of them
     *
     * @param array<string, mixed> $shared data, runIn, setup, closeAfter, once of the scenario buttons
     * @return list<array<string, mixed>>
     */
    public static function cardsOf(string $lines, array $shared = []): array
    {
        $cards = [];
        foreach (preg_split('/\R/', $lines) ?: [] as $line) {
            $first = true;
            foreach (explode(' | ', $line) as $button) {
                if (trim($button) === '') {
                    continue;
                }
                $parts = preg_split('/\s*(?:→|⇒|->|=>)\s*/u', trim($button), 2) ?: [];
                if (count($parts) !== 2 || trim($parts[0]) === '') {
                    throw new \InvalidArgumentException(sprintf('buttons: "%s" is not a button: open the step and make it a card', trim($button)));
                }
                [$label, $target] = [trim($parts[0]), trim($parts[1])];
                $card = ['label' => $label, 'newRow' => $first && $cards !== []];
                if (preg_match('/^scenario:\s*(.*)$/i', $target, $m)) {
                    $card += ['does' => 'scenario', 'scenario' => trim($m[1])] + $shared;
                } else {
                    $card += match (strtolower($target)) {
                        'save' => ['does' => 'save'],
                        'delete' => ['does' => 'delete'],
                        'press' => ['does' => 'answer'],
                        default => ['does' => 'link', 'link' => $target],
                    };
                }
                $cards[] = $card;
                $first = false;
            }
        }

        return $cards;
    }

    /**
     * The keyboard with the save button of a message turned to ✓ Saved
     *
     * @param array<string, mixed> $markup the reply_markup of the message
     * @return array<string, mixed>
     */
    public static function saved(array $markup): array
    {
        foreach ($markup['inline_keyboard'] ?? [] as $r => $row) {
            foreach ($row as $b => $button) {
                if (($button['callback_data'] ?? null) === self::SAVE) {
                    $markup['inline_keyboard'][$r][$b] = ['text' => '✓ Saved', 'callback_data' => self::SAVED];
                }
            }
        }

        return $markup;
    }

    /**
     * The address of the first link button, if there is one
     *
     * @param ?array<string, mixed> $markup
     */
    public static function firstUrl(?array $markup): ?string
    {
        foreach ($markup['inline_keyboard'] ?? [] as $row) {
            foreach ($row as $button) {
                if (isset($button['url'])) {
                    return (string) $button['url'];
                }
            }
        }

        return null;
    }
}
