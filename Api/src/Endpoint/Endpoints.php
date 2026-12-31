<?php declare(strict_types=1);

namespace Modules\Api\Endpoint;

use Silent\Console\Module\ModuleFinder;
use Silent\Core\Project;

/**
 * The endpoints the modules bring (AsEndpoint in src/Api/ of a module). Read from the files, so that
 * the API need not ask the database to build its routes: whether the module is installed is asked
 * when one is called (EndpointListener).
 */
final class Endpoints
{
    public const PREFIX = '/api/m';

    /** @var ?list<Endpoint> */
    private static ?array $all = null;

    /** @return list<Endpoint> */
    public static function all(): array
    {
        if (self::$all !== null) {
            return self::$all;
        }
        $all = [];
        $paths = [];
        foreach ((new ModuleFinder(Project::dir()))->find() as $info) {
            if ($info->error !== null) {
                continue;
            }
            $dir = self::dirOf($info->class);
            if ($dir === null) {
                continue;
            }
            $namespace = substr($info->class, 0, (int) strrpos($info->class, '\\')) . '\\Api\\';
            foreach (glob($dir . '/*.php') ?: [] as $file) {
                $class = $namespace . basename($file, '.php');
                if (!class_exists($class)) {
                    continue;
                }
                $attribute = (new \ReflectionClass($class))->getAttributes(AsEndpoint::class)[0] ?? null;
                if ($attribute === null) {
                    continue;
                }
                $endpoint = new Endpoint($info->class, $info->shortName(), $class, $attribute->newInstance());
                foreach ($endpoint->attribute->methods as $method) {
                    $key = strtoupper($method) . ' ' . $endpoint->path();
                    if (isset($paths[$key])) {
                        throw new \LogicException(sprintf('%s: %s is %s already', $class, $key, $paths[$key]));
                    }
                    $paths[$key] = $class;
                }
                $all[] = $endpoint;
            }
        }

        return self::$all = $all;
    }

    /**
     * What the routes depend on: the endpoint files and when they changed. The kernel keeps its cache
     * under it, so a module installed, removed or changed gets its routes without clearing anything
     */
    public static function fingerprint(): string
    {
        $files = glob(Project::dir() . '/{modules,vendor/*}/*/src/Api/*.php', GLOB_BRACE) ?: [];
        $parts = [];
        foreach ($files as $file) {
            $parts[] = $file . ':' . (int) @filemtime($file);
        }
        sort($parts);

        return substr(hash('xxh128', implode("\n", $parts)), 0, 12);
    }

    /** IsolatedDisplay → isolated-display */
    public static function slug(string $module): string
    {
        return strtolower((string) preg_replace('/(?<=[a-z0-9])(?=[A-Z])|(?<=[A-Z])(?=[A-Z][a-z])/', '-', $module));
    }

    /** @internal tests */
    public static function reset(): void
    {
        self::$all = null;
    }

    private static function dirOf(string $class): ?string
    {
        if (!class_exists($class)) {
            return null;
        }
        $file = (new \ReflectionClass($class))->getFileName();
        $dir = $file !== false ? dirname($file) . '/Api' : null;

        return $dir !== null && is_dir($dir) ? $dir : null;
    }
}
