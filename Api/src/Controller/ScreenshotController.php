<?php declare(strict_types=1);

namespace Modules\Api\Controller;

use Modules\Api\Grid;
use Silent\Core\Command\CDP\CdpCall;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * What the current tab of a session shows, for the live view of the site: jpeg by default (small, quick
 * to poll), ?format=png, ?quality=1..100 for jpeg. The image is in device pixels: divide by
 * devicePixelRatio (GET /sessions/{id}, viewport) for the CSS pixels of clickAt.
 */
#[AsController]
final class ScreenshotController
{
    #[Route('/api/sessions/{id}/screenshot', name: 'api_session_screenshot', methods: ['GET'])]
    public function __invoke(string $id, Request $request): Response
    {
        $format = $request->query->getString('format', 'jpeg');
        if (!in_array($format, ['jpeg', 'png', 'webp'], true)) {
            throw new BadRequestHttpException('format is jpeg, png or webp');
        }
        $params = ['format' => $format];
        if ($format !== 'png') {
            $params['quality'] = max(1, min(100, $request->query->getInt('quality', 70)));
        }

        $shot = Grid::onWindow(Grid::session($id), static fn ($wd) => $wd->executeCDP(new CdpCall('Page.captureScreenshot', $params)));

        return new Response((string) base64_decode((string) ($shot['data'] ?? ''), true), Response::HTTP_OK, [
            'Content-Type' => "image/$format",
            'Cache-Control' => 'no-store',
        ]);
    }
}
