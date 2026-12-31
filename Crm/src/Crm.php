<?php declare(strict_types=1);

namespace Modules\Crm;

use Silent\Core\Module\BaseModule;
use Silent\Core\Module\Module;

/**
 * The bridge to the CRM: the only module that knows it. Other modules stay apart from it: one that
 * wants to look well there, or to start its scenarios, names an Adapter on its class
 *
 *   #[\Modules\Crm\Integration(TelegramForCrm::class)]
 *   final class Telegram extends Module
 *
 * An attribute is not loaded until someone reads it, so the module works without the bridge too; the
 * bridge reads it in the modules that are installed (Integrations). A module that is nothing without
 * the CRM extends CrmModule instead.
 *
 * What the CRM reads here (endpoints of the API, src/Api):
 *   GET  /api/m/crm/dashboard              the cards of the modules (Adapter::dashboard())
 *   GET  /api/m/crm/ui[?session=id]        what the actions show on the sessions now (Adapter::ui())
 *   GET  /api/m/crm/presentation           colours and icons of the collections, params naming a scenario
 *   POST /api/m/crm/preview                how a text of an action will look {action, params}
 *   GET  /api/m/crm/triggers               scenarios the modules ask to start (Adapter::triggers())
 *   POST /api/m/crm/triggers/{id}/take     taken: a second worker leaves it
 *   POST /api/m/crm/triggers/{id}/finish   how it went {ok, message, run, session}: back to the module
 */
#[BaseModule]
final class Crm extends Module
{
    public static function getDescription(): string
    {
        return 'The bridge to the CRM: what modules show there, and the scenarios they ask it to start';
    }
}
