<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Core\Module\BaseModule;
use Silent\Core\Module\Module;

/**
 * HTTP API of the project (API Platform), for a site that manages Silent:
 *
 *   bin/silent api:serve            http://127.0.0.1:8088/api, docs at /api/docs
 *
 *   GET    /api/sessions                     sessions of the grid, own ones marked (?own=1: only those)
 *   POST   /api/sessions                     a session of a Setup {"setup": "Setup", "mode": "new|reuse|replace"}
 *   GET    /api/sessions/{id}                with url, title, windows and viewport
 *   DELETE /api/sessions/{id}                only a session the project created
 *   POST   /api/sessions/{id}/navigation/{navigate|back|forward|refresh}
 *   POST   /api/sessions/{id}/element/{find|click|type|clear|text|attribute}
 *   POST   /api/sessions/{id}/mouse/{click|move|scroll}
 *   POST   /api/sessions/{id}/keyboard/{type|press}
 *   POST   /api/sessions/{id}/script/{execute|async}
 *   POST   /api/sessions/{id}/window/{list|switch|open|close}
 *   POST   /api/sessions/{id}/steps          any of them by name: {"action": "element.click", "selector": "#go"}
 *   POST   /api/sessions/{id}/module-actions/{name}   an action of a module: {"params": {...}};
 *                                                 409 when its module is not installed, or it needs the
 *                                                 module on and the Setup of the session has it off
 *   GET    /api/sessions/{id}/screenshot     image/jpeg (?format=png, ?quality=)
 *   POST   /api/modules/install              module:install: {"source": "vendor/pkg | git URL | https://…/x.zip | Name",
 *                                             "name"?, "setup"?}, or multipart archive=@x.zip; 201 {modules, log}
 *   DELETE /api/modules/{name}?files=1       module:remove (files: its directory in modules/ too)
 *   GET    /api/module-actions                  what modules can do in an open session (Module::actions()), with params;
 *                                             available: false (and why) when the module is not installed
 *   GET    /api/modules                      modules, installed or not, their state per Setup, settings, collections
 *   GET|PUT|DELETE /api/modules/{name}/settings   module-wide settings (Module::settingsClass()):
 *                                             PUT {"settings": {...}, "replace"?}; DELETE: the defaults again
 *   GET    /api/module-collections            collections of the modules (?module=): columns, operations
 *   GET    /api/module-collections/{name}     a collection with its items
 *   POST   /api/module-collections/{name}/operations/{op}   {"id"?, "params"?}: rename, delete, ...
 *   GET    /api/setups                       Setups and the modules they run (code + database)
 *   /api/m/<module>/…                   endpoints the modules bring (Endpoint\AsEndpoint in src/Api/ of a
 *                                             module): VNC of IsolatedDisplay, the bridge Crm, ...
 *   POST   /api/setups                       a Setup without code {"name", "description", "sessions": "new|reuse|replace"};
 *                                             PATCH, DELETE /api/setups/{name}
 *   PATCH  /api/setups/{setup}/modules/{module}   {"enabled": true, "params": {...}} (module:on / module:off)
 *   DELETE /api/setups/{setup}/modules/{module}   back to Setup::modules()
 *
 * A client with several users names the space of each: X-Silent-Space: u12 (Project::setSpace()). There
 * are only its own Setups, sessions, settings and files, and what reaches the computer is refused
 * (SpaceLimits). A module works where a Setup has it on (ModuleAccess); a BaseModule always.
 *
 * Every request but the docs needs the token: Authorization: Bearer <token> (or X-Api-Token).
 * SILENT_API_TOKEN, else var/api/token (api:serve creates it). SILENT_API_CORS: origins of the site.
 *
 * Nothing to add to Setup::modules(): the module only brings the API and the api:serve command.
 */
#[BaseModule]
class Api extends Module
{
    public static function getDescription(): string
    {
        return 'HTTP API (API Platform) for sessions, modules, Setups, steps and screenshots: api:serve';
    }
}
