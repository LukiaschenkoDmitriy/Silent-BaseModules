<?php declare(strict_types=1);

namespace Modules\Api\State;

use Modules\Api\ModuleParams;
use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Modules\Api\Resource\Module;
use Modules\Api\Setups;
use Modules\Api\Store;
use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleInfo;
use Modules\Api\ModuleAccess;
use Silent\Core\Module\BaseModule;
use Silent\Core\Module\SessionHooks;
use Silent\Core\Project;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @implements ProviderInterface<Module> */
final class ModuleProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $store = Store::find();
        $installed = [];
        foreach ($store?->installed() ?? [] as $row) {
            $installed[$row->class] = $row;
        }
        $setups = Setups::codeModules();

        $collections = \Modules\Api\Controller\ModuleSettingsController::catalog();
        $modules = [];
        foreach ((new ModuleFinder(Project::dir()))->find() as $info) {
            $modules[] = self::describe($info, $installed, $setups, $store, $collections);
        }

        if ($operation instanceof CollectionOperationInterface) {
            return $modules;
        }

        foreach ($modules as $module) {
            if (strcasecmp($module->name, (string) $uriVariables['name']) === 0 || $module->class === ltrim((string) $uriVariables['name'], '\\')) {
                return $module;
            }
        }

        throw new NotFoundHttpException("No module {$uriVariables['name']} in the project");
    }

    /**
     * @param array<string, \Silent\Core\Database\Entity\InstalledModule> $installed
     * @param array<string, list<string>> $setups Setup class => modules of its code
     */
    private static function describe(ModuleInfo $info, array $installed, array $setups, ?\Silent\Core\Module\ModuleStore $store, \Silent\Core\ModuleCollection\ModuleCollections $collections): Module
    {
        $row = $installed[$info->class] ?? null;
        $states = [];
        foreach ($setups as $setup => $code) {
            $enabled = $store?->setupModule($setup, $info->class)?->enabled;
            $states[Setups::short($setup)] = match (true) {
                $enabled === true && !ModuleAccess::there($info->class, $store) => 'on (not installed)',
                $enabled === true => 'on',
                $enabled === false => 'off',
                in_array($info->class, $code, true) => 'code',
                // it has nothing to do as a session starts: it works while nobody turns it off
                $store !== null && !SessionHooks::of($info->class) && ModuleAccess::on($info->class, $setup, $store) => 'on',
                default => '-',
            };
        }

        return new Module(
            name: $info->shortName(),
            class: $info->class,
            description: $info->description,
            source: $info->source,
            installed: $row === null ? null : ['source' => $row->source, 'package' => $row->package, 'version' => $row->version],
            setups: $states,
            error: $info->error,
            paramsSchema: $info->error === null ? ModuleParams::schema($info->class) : null,
            attachable: !BaseModule::is($info->class),
            base: BaseModule::is($info->class),
            settings: $info->error === null ? self::settings($info->class) : null,
            collections: array_map(static fn ($c): array => $c->toArray(), $collections->ofModule($info->class)),
        );
    }

    /** @return ?array<string, mixed> */
    private static function settings(string $class): ?array
    {
        try {
            return \Silent\Core\Module\ModuleSettings::describe($class);
        } catch (\Throwable $e) {
            return ['fields' => [], 'values' => [], 'stored' => [], 'error' => $e->getMessage()];
        }
    }
}
