<?php declare(strict_types=1);

namespace Modules\Crm;

/**
 * On the class of a module: its Adapter for the CRM. Nothing loads it while the module Crm is not
 * there: the module works without it.
 *
 *   #[\Modules\Crm\Integration(TelegramForCrm::class)]
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class Integration
{
    /** @param class-string<Adapter> $adapter */
    public function __construct(public readonly string $adapter) {}
}
