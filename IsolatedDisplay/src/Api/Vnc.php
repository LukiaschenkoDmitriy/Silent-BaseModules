<?php declare(strict_types=1);

namespace Modules\IsolatedDisplay\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Modules\Api\Grid;
use Modules\IsolatedDisplay\Vnc as DisplayVnc;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/**
 * POST /api/m/isolated-display/sessions/{sessionId}/vnc: a look at the screen of a session over VNC,
 * for one viewer (noVNC). x11vnc on the display the module gave the session, on a port of the machine
 * of the API, with a password of its own; it ends when the viewer leaves, or when none connects within
 * connectWithin seconds. Only the API reads this file (an endpoint of the module Api).
 *
 * Gives {display, host, port, password (8 characters), websocket, connectWithin, layouts: the keyboard
 * layouts of the display in group order (us, ua, ...): ISO_Next_Group goes to the next}.
 */
#[AsEndpoint('/sessions/{sessionId}/vnc', methods: ['POST'], summary: 'A VNC server on the display of the session for one viewer: where to connect and the password', status: 201)]
final class Vnc
{
    /** @return array<string, mixed> */
    public function __invoke(string $sessionId): array
    {
        Grid::info($sessionId); // 404 for a session not open
        $display = DisplayVnc::displayOf($sessionId)
            ?? throw new NotFoundHttpException("Session $sessionId is on no display of IsolatedDisplay on this machine");
        try {
            $vnc = DisplayVnc::open($display);
        } catch (\RuntimeException $e) {
            throw new UnprocessableEntityHttpException($e->getMessage(), $e);
        }

        return [
            'display' => $vnc['display'],
            'host' => $vnc['host'],
            'port' => $vnc['port'],
            'password' => $vnc['password'],
            'websocket' => sprintf('ws://%s:%d', $vnc['host'], $vnc['port']),
            'connectWithin' => $vnc['connectWithin'],
            'layouts' => $vnc['layouts'],
        ];
    }
}
