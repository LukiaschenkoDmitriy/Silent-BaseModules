<?php declare(strict_types=1);

namespace Modules\Api\State;

use Modules\Api\ModuleAccess;
use Modules\Api\ModuleParams;
use Silent\Core\Module\BaseModule;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Modules\Api\Resource\SetupModule;
use Modules\Api\Setups;
use Modules\Api\Store;
use Silent\Console\Module\ModuleFinder;
use Silent\Core\DI\Container;
use Silent\Core\Project;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/** @implements ProviderInterface<SetupModule> */
final class SetupModuleProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): SetupModule
    {
        return self::load((string) $uriVariables['setup'], (string) $uriVariables['module']);
    }

    public static function load(string $setupName, string $moduleName): SetupModule
    {
        $setup = Setups::resolve($setupName);
        $module = (new ModuleFinder(Project::dir()))->resolve($moduleName)?->class
            ?? throw new NotFoundHttpException("No module $moduleName in the project");

        $store = Store::get();
        $row = $store->setupModule($setup, $module);
        $code = Setups::classOf($setup)::modules(new Container());
        $inCode = in_array($module, array_map(static fn ($k, $v): string => is_int($k) ? (string) $v : (string) $k, array_keys($code), $code), true);

        $codeParams = null;
        foreach ($code as $key => $value) {
            if (is_string($key) && $key === $module) {
                $codeParams = is_array($value) ? $value : null;
            }
        }
        $effective = ModuleParams::effective($module, $row?->params ?? $codeParams);

        return new SetupModule(
            setup: Setups::short($setup),
            module: Setups::short($module),
            enabled: $row?->enabled,
            params: $row?->params,
            codeParams: $codeParams,
            effectiveParams: $effective['params'],
            paramsErrors: $effective['errors'],
            unknownParams: $effective['unknown'],
            inCode: $inCode,
            installed: ModuleAccess::there($module, $store),
            on: ModuleAccess::on($module, $setup, $store),
            attachable: !BaseModule::is($module),
            paramsSchema: ModuleParams::schema($module),
        );
    }
}
