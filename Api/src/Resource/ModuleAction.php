<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Modules\Api\State\ModuleActionProvider;

/**
 * Something a module can do in an open session (Silent\Core\ModuleAction\ModuleAction), described so
 * that a client builds the form of its params: POST /sessions/{id}/module-actions/{name} runs it.
 */
#[ApiResource(
    shortName: 'ModuleAction',
    operations: [
        new GetCollection(uriTemplate: '/module-actions', description: 'The actions of the modules of the project, with their params', provider: ModuleActionProvider::class),
        new Get(
            uriTemplate: '/module-actions/{name}',
            requirements: ['name' => '[A-Za-z0-9][A-Za-z0-9._-]*'],
            description: 'An action by its name, e.g. action-replay.play',
            provider: ModuleActionProvider::class,
        ),
    ],
)]
final class ModuleAction
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $name = '',
        public string $label = '',
        public string $description = '',
        /** Class of the module that has it */
        public string $module = '',
        /** Short name of the module */
        public string $moduleName = '',
        /** The fields of its params (as paramsSchema of modules), null: it takes none */
        public ?array $paramsSchema = null,
        /** What a later step can take from its result: {name, type, label, path, description, items} */
        public array $outputs = [],
        /** Whether it can run: its module is installed (bin/silent module:install) */
        public bool $available = true,
        /** Why it cannot run, when it cannot */
        public ?string $unavailable = null,
        /** Runs only on a session whose Setup has its module on: it builds on what the module does as a session starts */
        public bool $needsModuleOn = false,
        /** Goes on in the background until stopped: POST /sessions/{id}/module-actions/{name}/stop */
        public bool $stoppable = false,
        /** Ends by itself in the background (a replay): a client waits for GET .../status to leave running */
        public bool $awaitable = false,
    ) {}
}
