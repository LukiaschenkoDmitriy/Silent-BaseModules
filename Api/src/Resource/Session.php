<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Post;
use Modules\Api\State\SessionCreateProcessor;
use Modules\Api\State\SessionDeleteProcessor;
use Modules\Api\State\SessionProvider;

/**
 * A browser session of the grid. "owner" is the Setup of the project that created it; null for a
 * session of another program, which the API shows but never closes.
 */
#[ApiResource(
    shortName: 'Session',
    operations: [
        new GetCollection(uriTemplate: '/sessions', description: 'Sessions of the grid (?own=1: only those of the project)', provider: SessionProvider::class),
        new Get(uriTemplate: '/sessions/{id}', description: 'A session with its page: url, title, windows, viewport', provider: SessionProvider::class),
        new Post(uriTemplate: '/sessions', description: 'A session of a Setup, with its modules (not its run())', input: SessionInput::class, processor: SessionCreateProcessor::class),
        new Delete(uriTemplate: '/sessions/{id}', description: 'Closes a session the project created', provider: SessionProvider::class, processor: SessionDeleteProcessor::class),
    ],
)]
final class Session
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public string $id = '',
        /** Setup class that created it, null when the project did not */
        public ?string $owner = null,
        public bool $own = false,
        public ?string $browserName = null,
        public ?string $browserVersion = null,
        /** When the grid started it (ISO 8601) */
        public ?string $start = null,
        public ?string $node = null,
        /** Current page (single session only) */
        public ?string $url = null,
        public ?string $title = null,
        /** Window handles; the current one first (single session only) */
        public ?array $windows = null,
        /** CSS size of the page and devicePixelRatio, to map a screenshot to clickAt (single session only) */
        public ?array $viewport = null,
        /**
         * Stoppable module actions that run in it now: {action, label, module, since, info}
         *
         * @var list<array<string, mixed>>
         */
        public array $running = [],
    ) {}
}
