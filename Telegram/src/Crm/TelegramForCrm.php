<?php declare(strict_types=1);

namespace Modules\Telegram\Crm;

use Modules\Crm\Adapter;
use Modules\Crm\Dashboard;
use Modules\Crm\Page;
use Modules\Crm\Trigger;
use Modules\Crm\TriggerResult;
use Modules\Crm\Ui;
use Modules\Telegram\Collection\Bot;
use Modules\Telegram\Format;
use Modules\Telegram\Presses;
use Modules\Telegram\Store;
use Silent\Core\ModuleAction\ActionStatus;

/**
 * Telegram in the CRM (the module Crm reads it from Integration on the class Telegram; without that
 * module nothing loads this file): what Send a message and Ask show on a session, the cards of the bot
 * on the dashboard, how a message will look, and the presses of scenario buttons as triggers that
 * start the scenarios.
 */
final class TelegramForCrm extends Adapter
{
    /** A press waits this long before the dashboard asks whether the scenarios are taken at all */
    public const LATE = 30;

    public function __construct(private readonly ?Store $store = null, private readonly ?Presses $presses = null) {}

    public function ui(): array
    {
        return [
            'telegram.send' => Ui::make()
                ->badge(Ui::VIEWER, 'Waiting for a Telegram press {timer}', tone: 'info', icon: 'clock')
                ->button(Ui::VIEWER, 'Stop', tone: 'danger', icon: 'stop')
                ->badge(Ui::LIST, 'Telegram {timer}', tone: 'info', icon: 'clock')
                ->notice(Ui::VIEWER, 'Telegram: {error}', tone: 'danger', when: ActionStatus::FAILED, for: 15, icon: 'warning'),
            'telegram.ask' => Ui::make()
                ->badge(Ui::VIEWER, 'Waiting for a Telegram reply {timer}', tone: 'info', icon: 'clock')
                ->button(Ui::VIEWER, 'Stop', tone: 'danger', icon: 'stop')
                ->badge(Ui::LIST, 'Telegram {timer}', tone: 'info', icon: 'clock')
                ->notice(Ui::VIEWER, 'Telegram reply: {result.text}', tone: 'success', when: ActionStatus::FINISHED, for: 8, icon: 'check')
                ->notice(Ui::VIEWER, 'Telegram: {error}', tone: 'danger', when: ActionStatus::FAILED, for: 15, icon: 'warning'),
        ];
    }

    /** The bot (telegram:bot), and the scenario buttons pressed that the CRM has not taken */
    /** Who the bot talks to, and its log, in the menu of the CRM: apart from the page of the module */
    public function pages(): array
    {
        return [
            Page::make('chats', 'Chats')->icon('chat')->group('Telegram')->sort(1)
                ->description('Who the bot talks to: the chats it answers and the one messages go to')
                ->settings(['allowedChats', 'defaultChat'], 'Who the bot talks to')
                ->collection('telegram.chats'),
            Page::make('messages', 'Messages')->icon('list')->group('Telegram')->sort(2)
                ->collection('telegram.messages')
                ->collection('telegram.saved'),
        ];
    }

    public function dashboard(): ?Dashboard
    {
        $store = $this->store();
        $bot = $store->bot();
        $state = Bot::state($store);
        $waiting = array_values(array_filter($store->presses(), static fn (array $p): bool => $p['state'] === Store::PRESS_WAITING));
        $oldest = $waiting === [] ? null : min(array_map(static fn (array $p): int => (int) strtotime((string) $p['at']), $waiting));
        $late = $oldest !== null && time() - $oldest > self::LATE;

        return Dashboard::make()
            ->stat('Telegram bot', ucfirst($state), match ($state) {
                'runs' => isset($bot['username']) ? '@' . $bot['username'] : 'asks Telegram',
                'not answering' => (string) ($bot['error'] ?? 'it has not asked Telegram for a while'),
                default => 'start it: php ./vendor/bin/silent telegram:bot',
            }, tone: match ($state) {
                'runs' => 'success',
                'not answering' => 'danger',
                default => 'warning',
            }, icon: $state === 'runs' ? 'check' : 'warning')
            ->stat('Scenario buttons', $waiting === [] ? 'None waiting' : count($waiting) . ' waiting', match (true) {
                $waiting === [] => 'the CRM starts the scenarios of the buttons pressed',
                $late => 'waiting since ' . date('H:i:s', $oldest) . ': does php artisan scenario:triggers run in the CRM?',
                default => 'the CRM takes them in a moment',
            }, tone: $late ? 'warning' : ($waiting === [] ? 'gray' : 'info'), icon: $late ? 'warning' : 'bolt');
    }

    public function tones(): array
    {
        return [
            'telegram.bot' => ['state' => ['runs' => 'success', 'stopped' => 'gray', 'not answering' => 'danger', 'never ran' => 'gray']],
            'telegram.messages' => ['direction' => ['out' => 'primary', 'in' => 'success']],
            'telegram.chats' => ['status' => ['allowed' => 'success', 'pending' => 'warning', 'blocked' => 'danger']],
            'telegram.hooks' => ['state' => ['waiting' => 'info', 'taken' => 'info', 'started' => 'success', 'failed' => 'danger']],
        ];
    }

    public function icons(): array
    {
        return [
            'telegram.saved' => ['remove' => 'x', 'delete' => 'trash'],
            'telegram.messages' => ['send' => 'upload', 'resend' => 'refresh', 'delete' => 'trash', 'forget' => 'x'],
            'telegram.chats' => ['allow' => 'check', 'block' => 'x', 'make-default' => 'bolt', 'send' => 'upload', 'forget' => 'trash'],
        ];
    }

    public function scenarioParams(): array
    {
        return ['telegram.send' => ['buttons.*.scenario']];
    }

    /**
     * A message as the chat will show it: the text by its format (templates as they are), what Telegram
     * would refuse, the picture, the buttons in their rows
     */
    public function preview(string $action, array $params): ?string
    {
        if (!in_array($action, ['telegram.send', 'telegram.ask'], true)) {
            return null;
        }
        $text = (string) ($params['text'] ?? $params['question'] ?? '');
        $format = Format::tryFrom((string) ($params['format'] ?? 'plain')) ?? Format::Plain;
        $problems = $format === Format::Html ? self::problems($text) : [];
        $html = match ($format) {
            Format::Plain => htmlspecialchars($text, ENT_NOQUOTES | ENT_SUBSTITUTE, 'UTF-8'),
            Format::Markdown => Format::markdown($text),
            Format::Html => $text,
        };
        // Telegram's own tags, as the CRM keeps a few: a spoiler is a span
        $html = (string) preg_replace(['~<tg-spoiler>~', '~</tg-spoiler>~', '~<(/?)(strong)>~', '~<(/?)(em)>~', '~<(/?)(ins)>~', '~<(/?)(strike|del)>~'], ['<span class="spoiler">', '</span>', '<$1b>', '<$1i>', '<$1u>', '<$1s>'], $html);
        $out = '';
        $picture = trim((string) ($params['imageUrl'] ?? ''));
        if ($picture !== '' || ($params['screenshot'] ?? false) === true) {
            $out .= '<i>[' . ($picture !== '' ? 'picture: ' . htmlspecialchars($picture, ENT_QUOTES, 'UTF-8') : 'screenshot of the session') . ']</i><br>';
        }
        $out .= nl2br($html, false);
        $out .= self::buttons(is_array($params['buttons'] ?? null) ? $params['buttons'] : []);
        foreach ($problems as $problem) {
            $out .= '<div class="problem">' . htmlspecialchars($problem, ENT_QUOTES, 'UTF-8') . '</div>';
        }

        return $out;
    }

    public function triggers(): iterable
    {
        foreach (array_reverse($this->store()->presses()) as $press) {
            if ($press['state'] !== Store::PRESS_WAITING) {
                continue;
            }
            yield new Trigger(
                id: (string) $press['id'],
                source: 'Telegram',
                scenario: (string) $press['scenario'],
                at: (int) strtotime((string) $press['at']),
                data: $press['data'] ?? null,
                meta: [
                    'chat' => (string) $press['chat'],
                    'messageId' => (int) ($press['messageId'] ?? 0),
                    'from' => (string) ($press['from'] ?? ''),
                    'button' => (string) ($press['label'] ?? ''),
                ],
                label: (string) ($press['label'] ?? '') ?: null,
                policy: in_array($press['runIn'] ?? null, Trigger::POLICIES, true) ? $press['runIn'] : Trigger::SAME_OR_NEW,
                session: isset($press['session']) ? (string) $press['session'] : null,
                setup: isset($press['setup']) && $press['setup'] !== '' ? (string) $press['setup'] : null,
                close: (bool) ($press['closeAfter'] ?? true),
            );
        }
    }

    public function take(string $id): bool
    {
        return $this->store()->takePress($id);
    }

    public function finish(string $id, TriggerResult $result): void
    {
        $presses = $this->presses ?? new Presses($this->store());
        if ($presses->handled($id, $result->ok, $result->message !== '' ? $result->message : null, $result->run, $result->session) === null) {
            throw new \Symfony\Component\HttpKernel\Exception\ConflictHttpException("The press $id was handled already, or is not known");
        }
    }

    private function store(): Store
    {
        return $this->store ?? Store::default();
    }

    /**
     * Tags Telegram does not take in HTML (b, i, u, s, a, code, pre, blockquote, tg-spoiler and their other names)
     *
     * @return list<string>
     */
    private static function problems(string $html): array
    {
        $allowed = ['b', 'strong', 'i', 'em', 'u', 'ins', 's', 'strike', 'del', 'a', 'code', 'pre', 'blockquote', 'tg-spoiler', 'span', 'tg-emoji'];
        $problems = [];
        preg_match_all('~<\s*/?\s*([a-zA-Z][\w-]*)~', $html, $m);
        foreach (array_unique(array_map('strtolower', $m[1])) as $tag) {
            if (!in_array($tag, $allowed, true)) {
                $problems[] = "<$tag> is not a tag Telegram takes (b, i, u, s, a, code, pre, blockquote, tg-spoiler)";
            }
        }

        return $problems;
    }

    /** @param list<mixed> $buttons the cards of the form: {label, does, newRow, ...} */
    private static function buttons(array $buttons): string
    {
        $rows = [];
        $row = [];
        foreach ($buttons as $button) {
            if (!is_array($button) || trim((string) ($button['label'] ?? '')) === '') {
                continue;
            }
            if (($button['newRow'] ?? false) === true && $row !== []) {
                $rows[] = $row;
                $row = [];
            }
            $row[] = '<span class="button">' . htmlspecialchars(trim((string) $button['label']), ENT_QUOTES, 'UTF-8') . '</span>';
        }
        if ($row !== []) {
            $rows[] = $row;
        }

        return implode('', array_map(static fn (array $r): string => '<div class="buttons">' . implode('', $r) . '</div>', $rows));
    }
}
