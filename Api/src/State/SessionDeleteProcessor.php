<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use Modules\Api\Grid;
use Modules\Api\Resource\Session;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Closes a session only when the project created it: a session of another program on the grid stays.
 *
 * @implements ProcessorInterface<Session, null>
 */
final class SessionDeleteProcessor implements ProcessorInterface
{
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        \assert($data instanceof Session);
        if (!$data->own || $data->owner === null) {
            throw new AccessDeniedHttpException("Session {$data->id} was not created by this project: it is left open");
        }

        // the connection forgets it too (the sessions table, or var/sessions.json)
        Grid::connection()->closeById($data->id);

        return null;
    }
}
