<?php declare(strict_types=1);

namespace Modules\Api\State;

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use Modules\Api\Grid;
use Modules\Api\Resource\Setup;
use Modules\Api\Setups;
use Silent\Core\DI\Container;
use Silent\Core\DI\ContainerLoader;
use Silent\Core\Project;
use Silent\Core\Setup\SetupOptions;

/** @implements ProviderInterface<Setup> */
final class SetupProvider implements ProviderInterface
{
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): object|array|null
    {
        $keys = $operation instanceof CollectionOperationInterface ? Setups::all() : [Setups::resolve((string) $uriVariables['name'])];
        $owned = Grid::owned();

        $setups = array_map(static fn (string $key): Setup => self::describe($key, $owned[$key] ?? null), $keys);

        return $operation instanceof CollectionOperationInterface ? $setups : $setups[0];
    }

    public static function describe(string $key, ?string $session): Setup
    {
        $stored = Setups::stored($key);
        $class = Setups::classOf($key);
        $code = $class::modules(new Container());
        $inCode = array_map(static fn ($k, $v): string => is_int($k) ? (string) $v : (string) $k, array_keys($code), $code);

        $modules = [];
        foreach (ContainerLoader::withDatabase($key, Project::dir(), $code) as $k => $params) {
            $module = is_int($k) ? (string) $params : (string) $k;
            $modules[] = [
                'name' => Setups::short($module),
                'class' => $module,
                'params' => is_int($k) ? null : $params,
                'from' => in_array($module, $inCode, true) ? 'code' : 'database',
            ];
        }

        $flags = $class::options();

        return new Setup(
            name: Setups::short($key),
            class: $stored === null ? $key : '',
            description: $stored->description ?? '',
            sessions: match (true) {
                (bool) ($flags & SetupOptions::ONLY_REUSE) => 'onlyReuse',
                (bool) ($flags & SetupOptions::REUSE_OR_CREATE) => 'reuse',
                (bool) ($flags & SetupOptions::REPLACE) => 'replace',
                default => 'new',
            },
            modules: $modules,
            session: $session,
        );
    }
}
