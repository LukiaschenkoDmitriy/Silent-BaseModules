<?php declare(strict_types=1);

namespace Modules\Crm;

use Modules\Api\ModuleAccess;
use Modules\Api\Store;
use Silent\Console\Module\ModuleFinder;
use Silent\Core\Project;

/**
 * The adapters of the modules on in some Setup of the space: Integration on the class of a module, or a CrmModule. A
 * module whose adapter cannot be made is left out (the others still show), with why in errors().
 */
final class Integrations
{
    /** @var array<string, string> module => why its adapter is not there */
    private array $errors = [];

    /** @param ?list<class-string> $modules the installed modules (null: from the database) */
    public function __construct(private readonly ?array $modules = null) {}

    /** @return array<string, Adapter> short name of the module (Telegram) => its adapter */
    public function all(): array
    {
        $adapters = [];
        foreach ($this->modules() as $class) {
            $name = substr($class, (int) strrpos($class, '\\') + 1);
            try {
                $adapter = self::adapterOf($class);
            } catch (\Throwable $e) {
                $this->errors[$name] = $e->getMessage();
                continue;
            }
            if ($adapter !== null) {
                $adapters[$name] = $adapter;
            }
        }

        return $adapters;
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }

    public function get(string $module): ?Adapter
    {
        foreach ($this->all() as $name => $adapter) {
            if (strcasecmp($name, $module) === 0) {
                return $adapter;
            }
        }

        return null;
    }

    /** @param class-string $class */
    public static function adapterOf(string $class): ?Adapter
    {
        if (!class_exists($class)) {
            return null;
        }
        if (is_subclass_of($class, CrmModule::class)) {
            return $class::crm();
        }
        $attribute = (new \ReflectionClass($class))->getAttributes(Integration::class)[0] ?? null;
        if ($attribute === null) {
            return null;
        }
        $adapter = $attribute->newInstance()->adapter;
        if (!is_subclass_of($adapter, Adapter::class)) {
            throw new \LogicException(sprintf('%s: Integration(%s) is no %s', $class, $adapter, Adapter::class));
        }

        return new $adapter();
    }

    /** @return list<class-string> */
    private function modules(): array
    {
        if ($this->modules !== null) {
            return $this->modules;
        }
        $store = Store::find();
        $modules = [];
        foreach ((new ModuleFinder(Project::dir()))->find() as $info) {
            if ($info->error === null && $store !== null && ModuleAccess::usable($info->class, $store)) {
                $modules[] = $info->class;
            }
        }

        return $modules;
    }
}
