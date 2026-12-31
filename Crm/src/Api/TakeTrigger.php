<?php declare(strict_types=1);

namespace Modules\Crm\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** The CRM takes a trigger: 409 when it is not waiting any more (another worker took it) */
#[AsEndpoint('/triggers/{id}/take', methods: ['POST'], summary: 'Takes a trigger (409: not waiting any more)')]
final class TakeTrigger
{
    /** @return array{id: string, taken: true} */
    public function __invoke(string $id): array
    {
        [$adapter, $local] = Triggers::owner($id);
        if (!$adapter->take($local)) {
            throw new ConflictHttpException("The trigger $id is not waiting");
        }

        return ['id' => $id, 'taken' => true];
    }
}
