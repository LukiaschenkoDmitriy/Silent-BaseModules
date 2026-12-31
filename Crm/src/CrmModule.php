<?php declare(strict_types=1);

namespace Modules\Crm;

use Silent\Core\Module\Module;

/**
 * A module that is nothing without the CRM: it extends this and needs the module Crm (in the require
 * of its composer.json). A module useful on its own names an Adapter with Integration instead.
 */
abstract class CrmModule extends Module
{
    /** Its adapter: what it is in the CRM */
    abstract public static function crm(): Adapter;
}
