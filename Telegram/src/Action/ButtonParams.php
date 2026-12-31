<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

use Silent\Core\Module\Params\Param;

/** A button under a message of Send a message */
final class ButtonParams
{
    public function __construct(
        #[Param('Label', 'What the button says', example: 'Відгукнутись')]
        public string $label = '',

        #[Param('Does', 'What a press does')]
        public ButtonAction $does = ButtonAction::Link,

        #[Param('Link', 'The page it opens (empty, as a template that gave nothing: the button is left out)', example: '{{ item.link }}', relevantWhen: 'does=link')]
        public ?string $link = null,

        #[Param('Scenario', 'The scenario to run: its name, or #id', example: 'OLXReply', relevantWhen: 'does=scenario')]
        public ?string $scenario = null,

        #[Param('Data', 'What the scenario gets: {{ context.runner.data }} there. A map ({{ item }}) or a text', example: '{{ item }}', relevantWhen: 'does=scenario')]
        public ?string $data = null,

        #[Param('Run in', 'Where the scenario runs. A free open session: one no scenario runs on is used again, not made each time', relevantWhen: 'does=scenario')]
        public RunIn $runIn = RunIn::SameOrNew,

        #[Param('Setup', 'The setup of a new session, and of the free one it looks for (empty: the setup of the session that sent it, else the default one)', example: 'Setup', relevantWhen: 'does=scenario')]
        public ?string $setup = null,

        #[Param('Close the new session', 'A new session is closed when its scenario ends (not with a free open session: it stays to be used again)', relevantWhen: 'does=scenario')]
        public bool $closeAfter = true,

        #[Param('Once', 'It runs once: the button turns to ✓, a second press does nothing', relevantWhen: 'does=scenario')]
        public bool $once = true,

        #[Param('New row', 'Starts a new row (off: next to the button before it)')]
        public bool $newRow = false,
    ) {
        if (trim($label) === '') {
            throw new \InvalidArgumentException('label: a button says something');
        }
        if ($does === ButtonAction::Scenario && trim((string) $scenario) === '') {
            throw new \InvalidArgumentException("scenario: \"$label\" runs a scenario: pick which");
        }
        $link = trim((string) $link);
        if ($does === ButtonAction::Link && $link !== '' && !preg_match('~^(https?|tg)://\S+$~i', $link)) {
            throw new \InvalidArgumentException("link: \"$label\": an address, https://…");
        }
    }

    /** Data as the scenario takes it: a map or a list when it is JSON, else the text; null: none */
    public function payload(): mixed
    {
        $data = trim((string) $this->data);
        if ($data === '') {
            return null;
        }
        $decoded = json_decode($data, true);

        return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : $this->data;
    }
}
