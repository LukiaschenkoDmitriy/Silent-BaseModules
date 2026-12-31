<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

/** Where the scenario of a button runs */
enum RunIn: string
{
    /** The session that sent the message; when it is closed (or busy), a new one */
    case SameOrNew = 'same-or-new';
    /** The session that sent the message: when it is closed, the scenario does not run */
    case Same = 'same';
    /** Always a new session */
    case New = 'new';
    /**
     * An open session of the project no scenario runs on (of the Setup, when one is given), the one
     * that sent the message first; none, a new one. It stays open: the next press takes it again
     */
    case Free = 'free';

    public function label(): string
    {
        return match ($this) {
            self::SameOrNew => 'The same session, else a new one',
            self::Same => 'Only the same session',
            self::New => 'A new session each time',
            self::Free => 'A free open session, else a new one (kept open)',
        };
    }
}
