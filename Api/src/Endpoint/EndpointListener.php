<?php declare(strict_types=1);

namespace Modules\Api\Endpoint;

use Modules\Api\ModuleAccess;
use Modules\Api\Store;
use Silent\Core\Module\BaseModule;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ViewEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Around an endpoint of a module: 404 while its module is on in no Setup, its answer as JSON, its
 * errors as problem+json
 */
final class EndpointListener
{
    public const ATTR = '_silent_endpoint';

    /** After the router (32) and the token (256) */
    #[AsEventListener(event: KernelEvents::REQUEST, priority: 16)]
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $module = $request->attributes->get(self::ATTR);
        if (!is_string($module)) {
            return;
        }
        $store = Store::find();
        if (!BaseModule::is($module) && ($store === null || !ModuleAccess::usable($module, $store))) {
            $event->setResponse(self::problem(Response::HTTP_NOT_FOUND, sprintf('The module %s is not on in any Setup', substr($module, (int) strrpos($module, '\\') + 1))));
        }
    }

    #[AsEventListener(event: KernelEvents::VIEW)]
    public function onView(ViewEvent $event): void
    {
        $request = $event->getRequest();
        if (!is_string($request->attributes->get(self::ATTR))) {
            return;
        }
        $result = $event->getControllerResult();
        $event->setResponse($result === null
            ? new Response(status: Response::HTTP_NO_CONTENT)
            : new JsonResponse($result, (int) $request->attributes->get('_silent_status', 200)));
    }

    #[AsEventListener(event: KernelEvents::EXCEPTION)]
    public function onException(ExceptionEvent $event): void
    {
        if (!is_string($event->getRequest()->attributes->get(self::ATTR))) {
            return;
        }
        $e = $event->getThrowable();
        $status = match (true) {
            $e instanceof HttpExceptionInterface => $e->getStatusCode(),
            $e instanceof \InvalidArgumentException => Response::HTTP_UNPROCESSABLE_ENTITY,
            default => Response::HTTP_INTERNAL_SERVER_ERROR,
        };
        $event->setResponse(self::problem($status, $e->getMessage()));
    }

    public static function problem(int $status, string $detail): JsonResponse
    {
        return new JsonResponse(
            ['title' => Response::$statusTexts[$status] ?? 'Error', 'status' => $status, 'detail' => $detail],
            $status,
            ['Content-Type' => 'application/problem+json'],
        );
    }
}
