<?php declare(strict_types=1);

namespace Modules\Crm\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Modules\Crm\TriggerResult;
use Symfony\Component\HttpFoundation\Request;

/** How the CRM handled a trigger, back to its module: {"ok": true, "message", "run", "session"} */
#[AsEndpoint('/triggers/{id}/finish', methods: ['POST'], summary: 'How a trigger went: {ok, message, run, session}')]
final class FinishTrigger
{
    /** @return array{id: string, ok: bool} */
    public function __invoke(string $id, Request $request): array
    {
        $body = json_decode($request->getContent() ?: '{}', true);
        $result = TriggerResult::from(is_array($body) ? $body : []);
        [$adapter, $local] = Triggers::owner($id);
        $adapter->finish($local, $result);

        return ['id' => $id, 'ok' => $result->ok];
    }
}
