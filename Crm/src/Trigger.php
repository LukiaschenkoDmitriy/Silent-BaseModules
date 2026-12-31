<?php declare(strict_types=1);

namespace Modules\Crm;

/**
 * A module asks the CRM to start a scenario (a button pressed in a chat, a time, a hook): which one,
 * with what, on which session. The CRM knows nothing of where it came from: source is a name, meta
 * goes to the run as it is ({{ context.runner.meta }}).
 */
final class Trigger
{
    /** The session that sent it, else a new one */
    public const SAME_OR_NEW = 'same-or-new';
    /** Only the session that sent it: not started when it is closed or busy */
    public const SAME = 'same';
    /** A new session each time */
    public const NEW = 'new';
    /** An open session no scenario runs on (the one that sent it first), else a new one; kept open */
    public const FREE = 'free';
    public const POLICIES = [self::SAME_OR_NEW, self::SAME, self::NEW, self::FREE];

    /**
     * @param array<string, mixed> $meta
     */
    public function __construct(
        /** Its id in the module: the bridge adds the module to it */
        public readonly string $id,
        /** Who asks, in words: Telegram */
        public readonly string $source,
        /** A scenario by its name, or #id */
        public readonly string $scenario,
        /** When it was asked (unix time) */
        public readonly int $at,
        /** {{ context.runner.data }} */
        public readonly mixed $data = null,
        /** What else the run gets: {{ context.runner.meta }} (chat, from, button, ...) */
        public readonly array $meta = [],
        /** What started it, in a few words: the label of a button */
        public readonly ?string $label = null,
        public readonly string $policy = self::SAME_OR_NEW,
        /** The session it came from, for same / same-or-new / free */
        public readonly ?string $session = null,
        /** The Setup of a new session (and of a free one), null: that of $session, else the default one */
        public readonly ?string $setup = null,
        /** A new session is closed when the run ends (not a free one) */
        public readonly bool $close = true,
    ) {
        if (!in_array($policy, self::POLICIES, true)) {
            throw new \InvalidArgumentException(sprintf('Trigger: no policy "%s" (%s)', $policy, implode(', ', self::POLICIES)));
        }
    }

    /** @return array<string, mixed> as the CRM reads it, id with the module (module:id) */
    public function toArray(string $module): array
    {
        return [
            'id' => $module . ':' . $this->id,
            'source' => $this->source,
            'scenario' => $this->scenario,
            'at' => $this->at,
            'label' => $this->label,
            'data' => $this->data,
            'meta' => (object) $this->meta,
            'session' => ['policy' => $this->policy, 'from' => $this->session, 'setup' => $this->setup, 'close' => $this->close],
        ];
    }
}
