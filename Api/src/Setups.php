<?php declare(strict_types=1);

namespace Modules\Api;

use Silent\Console\Support\SetupFinder;
use Silent\Core\Database\Entity\StoredSetup;
use Silent\Core\Project;
use Silent\Core\Setup\CoreSetup;
use Silent\Core\Setup\DatabaseSetup;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The Setups: the classes of the project (src/), and those kept in the database (DatabaseSetup), each by
 * its key: the class, or the name. A space has only its own, of the database.
 */
final class Setups
{
    /** @return list<string> */
    public static function all(): array
    {
        $classes = Project::space() !== null ? [] : array_values(array_filter(
            SetupFinder::find(Project::dir()),
            static fn (string $class): bool => is_subclass_of($class, CoreSetup::class),
        ));

        return [...$classes, ...array_map(static fn (StoredSetup $s): string => $s->name, Store::find()?->setups() ?? [])];
    }

    /** null: a class, not of the database */
    public static function stored(string $key): ?StoredSetup
    {
        return str_contains($key, '\\') ? null : array_find(Store::find()?->setups() ?? [], static fn (StoredSetup $s): bool => $s->name === $key);
    }

    /**
     * The class to boot; for one of the database DatabaseSetup, which stands for it from now on
     *
     * @return class-string<CoreSetup>
     */
    public static function classOf(string $key): string
    {
        $stored = self::stored($key);
        if ($stored === null) {
            return $key;
        }
        DatabaseSetup::choose($stored);

        return DatabaseSetup::class;
    }

    /** @return array<string, list<string>> key => the modules of its code */
    public static function codeModules(): array
    {
        $code = Project::space() !== null ? [] : SetupFinder::codeModules(Project::dir());

        return array_intersect_key($code, array_flip(self::all())) + array_fill_keys(self::all(), []);
    }

    /** @return string its key */
    public static function resolve(?string $name): string
    {
        $all = self::all();
        if ($name === null || $name === '') {
            if (count($all) === 1) {
                return $all[0];
            }
            throw new BadRequestHttpException(sprintf('Name the Setup, the project has %s', $all === [] ? 'none' : implode(', ', $all)));
        }

        $name = ltrim($name, '\\');
        $found = array_values(array_filter($all, static fn (string $c): bool => $c === $name || strcasecmp(self::short($c), $name) === 0));
        if (count($found) === 1) {
            return $found[0];
        }
        if ($found === []) {
            throw new NotFoundHttpException("No Setup $name in the project");
        }
        throw new BadRequestHttpException(sprintf('"%s" names several Setups, use the class: %s', $name, implode(', ', $found)));
    }

    public static function short(string $class): string
    {
        $pos = strrpos($class, '\\');

        return $pos === false ? $class : substr($class, $pos + 1);
    }
}
