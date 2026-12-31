<?php declare(strict_types=1);

namespace Modules\Api\Controller;

use Modules\Api\Grid;
use Modules\Api\Setups;
use Modules\Api\State\SetupProvider;
use Modules\Api\Store;
use Silent\Core\Database\Entity\StoredSetup;
use Silent\Core\Setup\SetupOptions;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Attribute\Route;

/** Setups made without code: {name, description, sessions: new|reuse|replace}. Their modules: /api/setups/{setup}/modules */
#[AsController]
final class SetupEditController
{
    private const OPENS = ['new' => 0, 'reuse' => SetupOptions::REUSE_OR_CREATE, 'replace' => SetupOptions::REPLACE];

    #[Route('/api/setups', name: 'api_setup_create', methods: ['POST'], priority: 10)]
    public function create(Request $request): JsonResponse
    {
        $body = (array) json_decode($request->getContent(), true);
        $name = $body['name'] ?? null;
        if (!is_string($name) || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D', $name)) {
            return self::wrong('name', 'Letters, digits and _, a letter first, 64 at most');
        }
        foreach (Setups::all() as $key) {
            if (strcasecmp(Setups::short($key), $name) === 0) {
                return self::wrong('name', 'There is a Setup with this name');
            }
        }
        $store = Store::get();
        $setup = new StoredSetup($store->project, $name);
        if (($wrong = self::fill($setup, $body)) !== null) {
            return $wrong;
        }
        $store->saveSetup($setup);

        return new JsonResponse(SetupProvider::describe($name, null), Response::HTTP_CREATED);
    }

    #[Route('/api/setups/{name}', name: 'api_setup_change', methods: ['PATCH'], priority: 10)]
    public function change(string $name, Request $request): JsonResponse
    {
        $setup = self::stored($name);
        if (($wrong = self::fill($setup, (array) json_decode($request->getContent(), true))) !== null) {
            return $wrong;
        }
        Store::get()->saveSetup($setup);

        return new JsonResponse(SetupProvider::describe($setup->name, Grid::owned()[$setup->name] ?? null));
    }

    #[Route('/api/setups/{name}', name: 'api_setup_delete', methods: ['DELETE'], priority: 10)]
    public function delete(string $name): JsonResponse
    {
        $setup = self::stored($name);
        if (isset(Grid::owned()[$setup->name])) {
            throw new ConflictHttpException("$setup->name has an open session: close it first");
        }
        Store::get()->removeSetup($setup);

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    private static function stored(string $name): StoredSetup
    {
        $key = Setups::resolve($name);

        return Setups::stored($key) ?? throw new ConflictHttpException(Setups::short($key) . ' is a class of the project: change its code');
    }

    /** @param array<string, mixed> $body */
    private static function fill(StoredSetup $setup, array $body): ?JsonResponse
    {
        $description = $body['description'] ?? $setup->description;
        if (!is_string($description) || mb_strlen($description) > 255) {
            return self::wrong('description', 'A text of 255 characters at most');
        }
        if (isset($body['sessions'])) {
            if (!is_string($body['sessions']) || !isset(self::OPENS[$body['sessions']])) {
                return self::wrong('sessions', 'One of ' . implode(', ', array_keys(self::OPENS)));
            }
            $setup->options = self::OPENS[$body['sessions']];
        }
        $setup->description = trim($description);

        return null;
    }

    private static function wrong(string $field, string $message): JsonResponse
    {
        return new JsonResponse(['title' => 'Invalid', 'status' => 422, 'detail' => $message, 'violations' => [['propertyPath' => $field, 'message' => $message]]], 422, ['Content-Type' => 'application/problem+json']);
    }
}
