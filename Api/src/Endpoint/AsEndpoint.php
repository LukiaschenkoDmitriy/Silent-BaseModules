<?php declare(strict_types=1);

namespace Modules\Api\Endpoint;

/**
 * An endpoint a module brings to the API: an invokable class in src/Api/ of the module. The API serves
 * it at /api/m/<module>/<path> (the module in kebab case: IsolatedDisplay → isolated-display), with the
 * token, the errors as problem+json and a place in /api/docs; the module writes only what it does.
 *
 *   #[AsEndpoint('/sessions/{sessionId}/vnc', methods: ['POST'], summary: 'A VNC viewer of a session')]
 *   final class Vnc
 *   {
 *       public function __invoke(string $sessionId, Request $request): array { ... }
 *   }
 *
 * __invoke() gets the route variables by name and the Request, like a Symfony controller; it returns
 * a Response, or anything JSON can hold (an array, a JsonSerializable; null: 204). An HttpException
 * gives its status, an \InvalidArgumentException 422. The class is a service: its constructor is
 * autowired. An endpoint of a module that is not installed answers 404.
 */
#[\Attribute(\Attribute::TARGET_CLASS)]
final class AsEndpoint
{
    /** @param list<string> $methods */
    public function __construct(
        /** Below /api/m/<module>, starting with / */
        public readonly string $path,
        public readonly array $methods = ['GET'],
        public readonly ?string $summary = null,
        /** The status of an answer that is no Response (201 for one that creates) */
        public readonly int $status = 200,
    ) {
        if (!str_starts_with($path, '/')) {
            throw new \InvalidArgumentException("AsEndpoint: the path \"$path\" starts with /");
        }
    }
}
