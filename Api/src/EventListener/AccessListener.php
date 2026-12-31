<?php declare(strict_types=1);

namespace Modules\Api\EventListener;

use Modules\Api\ApiToken;
use Silent\Core\Env\Env;
use Silent\Core\Project;
use Silent\Core\Session\SessionStore;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * The token on every request but the docs, and CORS for the origins of SILENT_API_CORS (comma
 * separated, * for any), so the site can call the API from its own origin.
 */
final class AccessListener
{
    public const ENV_CORS = 'SILENT_API_CORS';
    /**
     * The space of the user a client asks for (Project::setSpace()): only what is theirs is there. The
     * answer carries it back, so that a client knows it was kept to
     */
    public const SPACE = 'X-Silent-Space';
    /** Readable without the token: the docs and their assets, they hold no data */
    private const PUBLIC = '#^/(api/docs|api/contexts|bundles/)|^/api/?$#';

    #[AsEventListener(event: KernelEvents::REQUEST, priority: 256)]
    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }
        $request = $event->getRequest();

        if ($request->isMethod('OPTIONS') && $request->headers->has('Access-Control-Request-Method')) {
            $event->setResponse(new Response(status: Response::HTTP_NO_CONTENT));
            return;
        }
        if ($request->isMethod('GET') && preg_match(self::PUBLIC, $request->getPathInfo())) {
            return;
        }

        if (ApiToken::get() === null) {
            $event->setResponse(self::problem(Response::HTTP_SERVICE_UNAVAILABLE, 'No API token: start the API with bin/silent api:serve, or set ' . ApiToken::ENV));
            return;
        }
        if (!ApiToken::matches(self::token($request))) {
            $event->setResponse(self::problem(Response::HTTP_UNAUTHORIZED, 'Missing or wrong token: Authorization: Bearer <token> (bin/silent api:serve prints it)'));

            return;
        }
        $space = trim((string) $request->headers->get(self::SPACE));
        if ($space === '') {
            Project::setSpace(null);

            return;
        }
        try {
            Project::setSpace($space);
        } catch (\InvalidArgumentException $e) {
            $event->setResponse(self::problem(Response::HTTP_BAD_REQUEST, self::SPACE . ': ' . $e->getMessage()));

            return;
        }
        // whose session it is is kept only there
        if (!SessionStore::available($error)) {
            $event->setResponse(self::problem(Response::HTTP_SERVICE_UNAVAILABLE, "A space needs the database: $error"));
        }
    }

    #[AsEventListener(event: KernelEvents::RESPONSE)]
    public function onResponse(ResponseEvent $event): void
    {
        if ($event->isMainRequest() && ($space = Project::space()) !== null) {
            $event->getResponse()->headers->set(self::SPACE, $space);
        }
        $origin = $event->getRequest()->headers->get('Origin');
        if ($origin === null || !self::allowed($origin)) {
            return;
        }
        $headers = $event->getResponse()->headers;
        $headers->set('Access-Control-Allow-Origin', $origin);
        $headers->set('Access-Control-Allow-Methods', 'GET, POST, PATCH, DELETE, OPTIONS');
        $headers->set('Access-Control-Allow-Headers', 'Authorization, Content-Type, X-Api-Token');
        $headers->set('Access-Control-Max-Age', '600');
        $headers->set('Vary', 'Origin', false);
    }

    private static function token(Request $request): ?string
    {
        // "Bearer <token>", or the token alone (pasted into a client that does not add the scheme)
        $header = trim((string) $request->headers->get('Authorization', ''));
        if ($header !== '') {
            return preg_match('/^Bearer\s+(\S+)$/i', $header, $m) ? $m[1] : $header;
        }

        return $request->headers->get('X-Api-Token');
    }

    private static function allowed(string $origin): bool
    {
        $origins = array_filter(array_map('trim', explode(',', (string) Env::get(self::ENV_CORS, ''))));

        return in_array('*', $origins, true) || in_array(rtrim($origin, '/'), array_map(static fn (string $o): string => rtrim($o, '/'), $origins), true);
    }

    private static function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse(
            ['title' => Response::$statusTexts[$status] ?? 'Error', 'status' => $status, 'detail' => $detail],
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }
}
