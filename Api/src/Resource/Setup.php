<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Modules\Api\State\SetupProvider;

/** A Setup and the modules a new session of it runs (code merged with the database) */
#[ApiResource(
    shortName: 'Setup',
    operations: [
        new GetCollection(uriTemplate: '/setups', provider: SetupProvider::class),
        new Get(uriTemplate: '/setups/{name}', provider: SetupProvider::class),
    ],
)]
final class Setup
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $name = '',
        /** Empty: made without code (POST /setups), it can be changed and deleted */
        public string $class = '',
        public string $description = '',
        /** SetupOptions of the class: reuse, onlyReuse, replace, or new without the attribute */
        public string $sessions = 'new',
        /** In run order: [{name, class, params, from: code|database}] */
        public array $modules = [],
        /** The session of this Setup open on the grid, if any */
        public ?string $session = null,
    ) {}
}
