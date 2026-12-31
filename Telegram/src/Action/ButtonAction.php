<?php declare(strict_types=1);

namespace Modules\Telegram\Action;

/** What a button under a message does */
enum ButtonAction: string
{
    /** Opens a page */
    case Link = 'link';
    /** A scenario runs: the press is queued for whoever runs them (with the module Crm: the CRM) */
    case Scenario = 'scenario';
    /** Keeps the message in Saved, the button turns to ✓ Saved */
    case Save = 'save';
    /** The bot deletes its message */
    case Delete = 'delete';
    /** An answer: Wait for a press gives which one */
    case Answer = 'answer';

    public function label(): string
    {
        return match ($this) {
            self::Link => 'Open a link',
            self::Scenario => 'Run a scenario',
            self::Save => 'Save',
            self::Delete => 'Delete the message',
            self::Answer => 'Answer (Wait for a press)',
        };
    }
}
