<?php declare(strict_types=1);

namespace Modules\Api\Controller;

use Modules\Api\Setups;
use Modules\Api\Store;
use Silent\Console\Module\ModuleDependencies;
use Silent\Console\Module\ModuleFinder;
use Silent\Console\Module\ModuleInstaller;
use Silent\Core\Database\Entity\InstalledModule;
use Silent\Core\Project;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\AsController;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;

/**
 * module:install and module:remove over HTTP, for the CRM: the same sources as the command (a composer
 * package, a git URL, a zip file or https URL to one, a module already in modules/), and a zip uploaded
 * as multipart (archive). They change the project (composer, modules/): one at a time, and the answer
 * carries what the command would have printed (log).
 */
#[AsController]
final class ModuleInstallController
{
    /** The module this API is: not removed through itself */
    public const API = \Modules\Api\Api::class;

    /**
     * JSON {source, name?, setup?}: setup turns it on there too (module:install --on --setup).
     * multipart: archive (a .zip), name?, setup?
     */
    #[Route('/api/modules/install', name: 'api_module_install', methods: ['POST'])]
    public function install(Request $request): JsonResponse
    {
        self::ownerOnly();
        $body = str_starts_with((string) $request->headers->get('Content-Type'), 'application/json')
            ? (array) json_decode($request->getContent(), true)
            : $request->request->all();
        $name = trim((string) ($body['name'] ?? '')) !== '' ? trim((string) $body['name']) : null;
        $setup = trim((string) ($body['setup'] ?? '')) !== '' ? Setups::resolve(trim((string) $body['setup'])) : null;

        $archive = $request->files->get('archive');
        $upload = null;
        if ($archive instanceof UploadedFile) {
            if (!$archive->isValid()) {
                throw new BadRequestHttpException('The archive did not upload: ' . $archive->getErrorMessage());
            }
            if (strtolower($archive->getClientOriginalExtension()) !== 'zip') {
                throw new BadRequestHttpException('Upload a .zip archive');
            }
            // the installer knows a zip by its name: keep .zip, and the name of the file for the module name
            $upload = sys_get_temp_dir() . '/silent-upload-' . bin2hex(random_bytes(6)) . '/' . basename($archive->getClientOriginalName());
            @mkdir(dirname($upload), 0700, true);
            $archive->move(dirname($upload), basename($upload));
            $source = $upload;
        } else {
            $source = trim((string) ($body['source'] ?? ''));
        }
        if ($source === '') {
            throw new BadRequestHttpException('Give a source (a composer package, a git URL, a .zip URL, a module in modules/) or upload an archive');
        }
        if (ModuleInstaller::sourceOf($source, Project::dir()) === null) {
            throw new BadRequestHttpException(sprintf('"%s" is not a composer package (vendor/name[:version]), a git URL, a zip archive or a module in modules/', $source));
        }

        $store = Store::get();
        // no one answers a password prompt here: a private repository without access fails instead of waiting
        putenv('GIT_TERMINAL_PROMPT=0');
        $log = new BufferedOutput(OutputInterface::VERBOSITY_NORMAL);
        try {
            $result = self::locked(static fn () => self::installer()->install($source, $name, $log));
        } catch (\Throwable $e) {
            return self::failed($e, $log);
        } finally {
            if ($upload !== null) {
                @unlink($upload);
                @rmdir(dirname($upload));
            }
        }

        // the modules it needs (extra.silent.requires), as module:install: installed before, or with it
        $have = [...array_map(static fn (InstalledModule $m): string => $m->class, $store->installed()), ...array_map(static fn ($m): string => $m->class, $result->modules)];
        foreach ($result->modules as $module) {
            $missing = ModuleDependencies::missing($module, $have);
            if ($missing !== []) {
                return self::failed(new \RuntimeException(sprintf('%s needs %s: install %s first. It is not registered; its files stay in %s', $module->shortName(), implode(', ', $missing), count($missing) > 1 ? 'them' : 'it', $result->path)), $log);
            }
        }

        $modules = [];
        foreach ($result->modules as $module) {
            $store->saveInstalled($module->class, $result->source, $archive instanceof UploadedFile && ($result->package === null || $result->package === $source) ? $archive->getClientOriginalName() : $result->package, $result->version, $result->path);
            if ($setup !== null) {
                $store->turn($setup, $module->class, true);
            }
            $modules[] = ['name' => $module->shortName(), 'class' => $module->class, 'description' => $module->description];
        }

        return new JsonResponse([
            'modules' => $modules,
            'source' => $result->source,
            'package' => $result->package,
            'version' => $result->version,
            'path' => $result->path,
            'attachedTo' => $setup !== null ? Setups::short($setup) : null,
            'log' => self::text($log),
        ], JsonResponse::HTTP_CREATED);
    }

    /** ?files=1: a git, zip or local module's directory in modules/ goes too (module:remove --delete) */
    #[Route('/api/modules/{name}', name: 'api_module_remove', methods: ['DELETE'], requirements: ['name' => '[A-Za-z0-9_\\\\/.-]+'])]
    public function remove(string $name, Request $request): JsonResponse
    {
        self::ownerOnly();
        $store = Store::get();
        $class = (new ModuleFinder(Project::dir()))->resolve($name)?->class;
        foreach ($class === null ? $store->installed() : [] as $row) {
            if ($row->class === ltrim($name, '\\') || strcasecmp($row->shortName(), $name) === 0 || $row->package === $name) {
                $class = $row->class;
            }
        }
        if ($class === null) {
            throw new NotFoundHttpException("No module $name in the project");
        }
        if ($class === self::API) {
            throw new ConflictHttpException('The API runs on this module: remove it with bin/silent module:remove Api');
        }
        $installed = $store->findInstalled($class);
        $files = $request->query->getBoolean('files');
        if ($installed === null) {
            throw new ConflictHttpException(Setups::short($class) . ' is not installed');
        }
        // an installed module that needs it goes first, as module:remove
        $others = [];
        foreach ($store->installed() as $other) {
            if ($other->class !== $class && ($info = (new ModuleFinder(Project::dir()))->resolve($other->class)) !== null) {
                $others[] = $info;
            }
        }
        $dependents = ModuleDependencies::dependents($class, $others);
        if ($dependents !== []) {
            throw new ConflictHttpException(sprintf('%s is needed by %s: remove %s first', Setups::short($class), implode(', ', $dependents), count($dependents) > 1 ? 'them' : 'it'));
        }

        $log = new BufferedOutput();
        try {
            self::locked(static fn () => self::installer()->uninstall($installed, $files, $log));
        } catch (\Throwable $e) {
            return self::failed($e, $log);
        }
        $store->removeInstalled($class);

        return new JsonResponse([
            'name' => Setups::short($class),
            'class' => $class,
            'done' => match (true) {
                $installed->source === InstalledModule::SOURCE_COMPOSER => "composer remove {$installed->package}",
                $files => "its directory {$installed->path} is deleted",
                default => "its files stay in {$installed->path}",
            },
            'log' => self::text($log),
        ]);
    }

    private static function installer(): ModuleInstaller
    {
        return new ModuleInstaller(new ModuleFinder(Project::dir()), Project::dir());
    }

    /**
     * One change of the project at a time: composer of two installs at once would break each other
     *
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private static function locked(callable $call): mixed
    {
        $lock = fopen(Project::dir() . '/var/module-install.lock', 'c');
        if ($lock === false || !flock($lock, LOCK_EX | LOCK_NB)) {
            throw new ConflictHttpException('Another module is being installed or removed: try again when it is done');
        }
        try {
            return $call();
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private static function failed(\Throwable $e, BufferedOutput $log): JsonResponse
    {
        if ($e instanceof ConflictHttpException) {
            throw $e;
        }

        return new JsonResponse([
            'title' => 'Not done',
            'detail' => $e->getMessage(),
            'status' => 422,
            'log' => self::text($log),
        ], 422);
    }

    private static function text(BufferedOutput $log): string
    {
        return trim((string) preg_replace('/\e\[[0-9;]*m/', '', $log->fetch()));
    }

    /** The files of modules/ are the same for every space */
    private static function ownerOnly(): void
    {
        if (Project::space() !== null) {
            throw new AccessDeniedHttpException('Only the owner of the project installs and removes modules');
        }
    }
}
