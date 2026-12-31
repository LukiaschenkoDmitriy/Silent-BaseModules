<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay;

/** A step only the user can do (sudo): $command is what to run */
final class NeedsInstallException extends \RuntimeException
{
    public function __construct(string $message, public readonly string $command)
    {
        parent::__construct($message);
    }
}
