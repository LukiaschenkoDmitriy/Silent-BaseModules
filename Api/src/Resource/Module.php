<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Modules\Api\State\ModuleProvider;

/** A module of the project (modules/ or a composer package), installed or not, and its state per Setup */
#[ApiResource(
    shortName: 'Module',
    operations: [
        new GetCollection(uriTemplate: '/modules', description: 'Modules of the project and their state in each Setup', provider: ModuleProvider::class),
        new Get(uriTemplate: '/modules/{name}', description: 'A module by its short name', provider: ModuleProvider::class),
    ],
)]
final class Module
{
    public function __construct(
        /** Short name: the class without its namespace */
        #[ApiProperty(identifier: true)]
        public string $name = '',
        public string $class = '',
        public string $description = '',
        /** local (modules/) or vendor (composer package) */
        public string $source = '',
        /** null when not installed (bin/silent module:install), else {source, package, version} */
        public ?array $installed = null,
        /** Setup short name => on (database) | off (database) | on (not installed) | code (Setup::modules()) | - */
        public array $setups = [],
        /** Why the module cannot be used, null when it can */
        public ?string $error = null,
        /**
         * The params it takes (Module::paramsClass()): name, type (string, text, integer, number,
         * boolean, enum, list, object), label, description, default, options, min, max, items, fields.
         * null: free-form params (a JSON object)
         *
         * @var ?list<array<string, mixed>>
         */
        public ?array $paramsSchema = null,
        /** A part of the project (BaseModule), always on: not one to choose */
        public bool $base = false,
        /** Whether a Setup turns it on and off: every module but the base ones */
        public bool $attachable = true,
        /**
         * Its module-wide settings (Module::settingsClass()): {fields, values, stored}; null: none.
         * GET|PUT|DELETE /api/modules/{name}/settings
         *
         * @var ?array<string, mixed>
         */
        public ?array $settings = null,
        /**
         * Its collections (Module::collections()): name, label, columns, operations, without the items
         * (GET /api/module-collections/{name})
         *
         * @var list<array<string, mixed>>
         */
        public array $collections = [],
    ) {}
}
