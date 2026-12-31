<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use Modules\Api\State\SetupModuleProcessor;
use Modules\Api\State\SetupModuleProvider;

/**
 * A module in a Setup, as the database sets it (module:on / module:off). PATCH with
 * application/merge-patch+json: {"enabled": true, "params": {...}}; DELETE goes back to Setup::modules().
 * A module in modules/ needs nothing else; one of composer has to be installed.
 */
#[ApiResource(
    shortName: 'SetupModule',
    operations: [
        new Get(uriTemplate: '/setups/{setup}/modules/{module}', uriVariables: ['setup' => new Link(fromClass: self::class, identifiers: ['setup']), 'module' => new Link(fromClass: self::class, identifiers: ['module'])], provider: SetupModuleProvider::class),
        new Patch(uriTemplate: '/setups/{setup}/modules/{module}', uriVariables: ['setup' => new Link(fromClass: self::class, identifiers: ['setup']), 'module' => new Link(fromClass: self::class, identifiers: ['module'])], provider: SetupModuleProvider::class, processor: SetupModuleProcessor::class),
        new Delete(uriTemplate: '/setups/{setup}/modules/{module}', uriVariables: ['setup' => new Link(fromClass: self::class, identifiers: ['setup']), 'module' => new Link(fromClass: self::class, identifiers: ['module'])], provider: SetupModuleProvider::class, processor: SetupModuleProcessor::class),
    ],
)]
final class SetupModule
{

    public function __construct(
        #[ApiProperty(identifier: true, writable: false)]
        public string $setup = '',
        #[ApiProperty(identifier: true, writable: false)]
        public string $module = '',
        /** on, off, or null when the database says nothing (the code decides) */
        public ?bool $enabled = null,
        /** Params of the database; null keeps those of the code. A PATCH is checked against paramsSchema (422 by param) */
        public ?array $params = null,
        /** Params Setup::modules() gives it, null when none */
        #[ApiProperty(writable: false)]
        public ?array $codeParams = null,
        /** What the module runs with: params of the database, else of the code, the defaults filled in; null when they do not fit */
        #[ApiProperty(writable: false)]
        public ?array $effectiveParams = null,
        /** param path => what is wrong with the params it would run with, null when they fit */
        #[ApiProperty(writable: false)]
        public ?array $paramsErrors = null,
        /** Keys of the params the module does not know (renamed or removed): left out */
        #[ApiProperty(writable: false)]
        public array $unknownParams = [],
        /** As GET /modules/{name}: the params it takes, null for free-form params */
        #[ApiProperty(writable: false)]
        public ?array $paramsSchema = null,
        /** Whether Setup::modules() lists it */
        #[ApiProperty(writable: false)]
        public bool $inCode = false,
        #[ApiProperty(writable: false)]
        public bool $installed = false,
        /** Whether it works in the sessions of the Setup, whoever says so */
        #[ApiProperty(writable: false)]
        public bool $on = false,
        /** false: a part of the project (BaseModule), always on */
        #[ApiProperty(writable: false)]
        public bool $attachable = true,
    ) {}
}
