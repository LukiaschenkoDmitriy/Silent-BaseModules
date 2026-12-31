<?php declare(strict_types=1);

namespace Modules\Api\EventListener;

use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Why a controller refused, as JSON {title, status, detail}: Symfony alone says only "Conflict".
 * The resources of API Platform say it themselves; a failure that is not an HTTP one stays unsaid.
 */
final class RefusalListener
{
    #[AsEventListener(event: KernelEvents::EXCEPTION)]
    public function __invoke(ExceptionEvent $event): void
    {
        $e = $event->getThrowable();
        if (!$e instanceof HttpExceptionInterface || $event->getRequest()->attributes->has('_api_resource_class')) {
            return;
        }
        $status = $e->getStatusCode();
        $title = Response::$statusTexts[$status] ?? 'Error';
        $event->setResponse(new JsonResponse(
            ['title' => $title, 'status' => $status, 'detail' => $e->getMessage() !== '' ? $e->getMessage() : $title],
            $status,
            ['Content-Type' => 'application/problem+json'] + $e->getHeaders(),
        ));
    }
}
