<?php declare(strict_types=1);

namespace Modules\Api\Controller;

use Modules\Api\ModuleAccess;
use Modules\Api\Store;
use Silent\Console\Module\ModuleFinder;
use Silent\Core\Module\ModuleSettings;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\ModuleAction\ActionContext;
use Silent\Core\ModuleAction\ActionFailedException;
use Silent\Core\ModuleCollection\CollectionDefinition;
use Silent\Core\ModuleCollection\ModuleCollections;
use Silent\Core\Project;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The settings of a module (Module::settingsClass(), kept in the database) and the collections of
 * the modules (Module::collections()): their items and their operations, for the module pages of the CRM.
 */
#[AsController]
final class ModuleSettingsController
{
    /** {module, fields: [ParamField], values: every setting now, stored: those kept} */
    #[Route('/api/modules/{name}/settings', name: 'api_module_settings', methods: ['GET'], priority: 10)]
    public function settings(string $name): JsonResponse
    {
        $module = self::module($name);

        return new JsonResponse(['module' => $module] + self::described($module));
    }

    /** JSON {settings: {name: value}, replace?: bool}: merged over those kept, or in place of them with replace */
    #[Route('/api/modules/{name}/settings', name: 'api_module_settings_save', methods: ['PUT', 'PATCH'], priority: 10)]
    public function save(string $name, Request $request): JsonResponse
    {
        $module = self::module($name);
        $body = self::body($request);
        $settings = $body['settings'] ?? null;
        if (!is_array($settings) || ($settings !== [] && array_is_list($settings))) {
            throw new BadRequestHttpException('Give {"settings": {"name": value, ...}}');
        }
        Store::get(); // a database to keep them in, else 503
        try {
            ModuleSettings::save($module, $settings, merge: !($body['replace'] ?? false));
        } catch (InvalidParamsException $e) {
            return self::invalid($e);
        }

        return new JsonResponse(['module' => $module] + self::described($module));
    }

    /** Forgets the settings kept: the defaults of the module again */
    #[Route('/api/modules/{name}/settings', name: 'api_module_settings_reset', methods: ['DELETE'], priority: 10)]
    public function reset(string $name): JsonResponse
    {
        $module = self::module($name);
        Store::get();
        ModuleSettings::reset($module);

        return new JsonResponse(['module' => $module] + self::described($module));
    }

    /** Every collection (or those of ?module=): name, label, module, columns, operations */
    #[Route('/api/module-collections', name: 'api_module_collections', methods: ['GET'])]
    public function collections(Request $request): JsonResponse
    {
        $all = self::catalog();
        $module = $request->query->get('module');
        $list = $module !== null && $module !== '' ? $all->ofModule(self::module((string) $module)) : $all->all();

        return new JsonResponse(array_map(static fn (CollectionDefinition $c): array => $c->toArray(), $list));
    }

    /** A collection with its items */
    #[Route('/api/module-collections/{name}', name: 'api_module_collection', methods: ['GET'])]
    public function collection(string $name): JsonResponse
    {
        $all = self::catalog();
        $collection = self::find($all, $name);
        try {
            $items = $all->items($collection);
        } catch (\Throwable $e) {
            return new JsonResponse(['title' => 'Not listed', 'detail' => $e->getMessage(), 'status' => 500], 500);
        }

        return new JsonResponse($collection->toArray() + ['items' => $items]);
    }

    /**
     * JSON {id?, params?}: runs an operation on the item id, or on the collection. 200 {name, result,
     * logs, durationMs}; 422 params that do not fit (violations) or the operation failed; 404 no item
     */
    #[Route('/api/module-collections/{name}/operations/{operation}', name: 'api_module_collection_operation', methods: ['POST'])]
    public function operation(string $name, string $operation, Request $request): JsonResponse
    {
        $all = self::catalog();
        $collection = self::find($all, $name);
        try {
            $op = $collection->operation($operation);
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage());
        }
        $body = self::body($request);
        $id = isset($body['id']) && $body['id'] !== '' ? (string) $body['id'] : null;
        if ($op->item && $id === null) {
            throw new BadRequestHttpException("$op->name runs on an item: give its id");
        }

        try {
            $result = $all->run($collection, $op->name, $id, $body['params'] ?? null, new ActionContext());
        } catch (InvalidParamsException $e) {
            return self::invalid($e);
        } catch (\OutOfBoundsException $e) {
            throw new NotFoundHttpException($e->getMessage());
        } catch (ActionFailedException $e) {
            return new JsonResponse(['title' => 'Not done', 'detail' => $e->getPrevious()?->getMessage() ?? $e->getMessage(), 'status' => 422, 'logs' => $e->logs], 422);
        }

        return new JsonResponse(['name' => $result->name, 'result' => $result->result, 'logs' => $result->logs, 'durationMs' => $result->durationMs]);
    }

    public static function catalog(): ModuleCollections
    {
        $modules = [];
        $store = Store::find();
        foreach ((new ModuleFinder(Project::dir()))->find() as $module) {
            if ($module->error === null && ($store === null || ModuleAccess::usable($module->class, $store))) {
                $modules[] = $module->class;
            }
        }

        return ModuleCollections::of($modules);
    }

    /** @return array{fields: list<array<string, mixed>>, values: array<string, mixed>, stored: array<string, mixed>}|array{fields: null, values: null, stored: null} */
    private static function described(string $module): array
    {
        $described = ModuleSettings::describe($module);
        if ($described === null) {
            return ['fields' => null, 'values' => null, 'stored' => null];
        }

        // a secret (Param secret) is not given out: null in values, whether it is kept in secrets
        return ['fields' => $described['fields'], 'values' => (object) $described['values'], 'stored' => (object) $described['stored'], 'secrets' => (object) ($described['secrets'] ?? [])];
    }

    /** @return class-string a module of the project that loads */
    private static function module(string $name): string
    {
        $info = (new ModuleFinder(Project::dir()))->resolve($name);
        if ($info === null) {
            throw new NotFoundHttpException("No module $name in the project");
        }
        if ($info->error !== null) {
            throw new NotFoundHttpException("$name does not load: $info->error");
        }

        return $info->class;
    }

    private static function find(ModuleCollections $all, string $name): CollectionDefinition
    {
        return $all->find($name) ?? throw new NotFoundHttpException("No collection $name (GET /api/module-collections)");
    }

    /** @return array<string, mixed> */
    private static function body(Request $request): array
    {
        $content = trim($request->getContent());
        if ($content === '') {
            return [];
        }
        $body = json_decode($content, true);
        if (!is_array($body)) {
            throw new BadRequestHttpException('The body is not a JSON object');
        }

        return $body;
    }

    private static function invalid(InvalidParamsException $e): JsonResponse
    {
        $violations = [];
        foreach ($e->errors as $path => $message) {
            $violations[] = ['propertyPath' => (string) $path, 'message' => $message];
        }

        return new JsonResponse([
            'title' => 'Invalid',
            'detail' => implode('; ', array_map(static fn (array $v): string => ($v['propertyPath'] !== '' ? $v['propertyPath'] . ': ' : '') . $v['message'], $violations)),
            'status' => 422,
            'violations' => $violations,
        ], 422);
    }
}
