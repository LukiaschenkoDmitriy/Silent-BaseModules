<?php declare(strict_types=1);

namespace Modules\Api\Command;

use Modules\Api\ApiToken;
use Silent\Core\Env\Env;
use Silent\Core\Project;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'api:serve', description: 'Serve the HTTP API of the project on localhost (API Platform, docs at /api/docs)')]
final class ApiServeCommand extends Command
{
    private const LOOPBACK = ['127.0.0.1', 'localhost', '::1', '[::1]'];

    public function __construct(private readonly string $projectDir)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('host', null, InputOption::VALUE_REQUIRED, 'Address to listen on (loopback only)', '127.0.0.1')
            ->addOption('port', 'p', InputOption::VALUE_REQUIRED, 'Port', '8088')
            ->addOption('workers', 'w', InputOption::VALUE_REQUIRED, 'Requests served at once (screenshots while a step runs)', '4')
            ->addOption('debug', null, InputOption::VALUE_NONE, 'Debug mode: errors with traces, the container rebuilt on changes')
            ->setHelp(<<<'HELP'
                Every request but the docs needs the token: <info>Authorization: Bearer <token></info>.
                The token is SILENT_API_TOKEN, else var/api/token (created on the first start).
                Xdebug is off in the server, it makes requests slow. To debug: <info>XDEBUG_MODE=debug bin/silent api:serve</info>.
                SILENT_API_CORS: origins the site calls the API from (comma separated).

                  <info>bin/silent api:serve</info>
                  <info>curl -H "Authorization: Bearer $(cat var/api/token)" http://127.0.0.1:8088/api/sessions</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $host = (string) $input->getOption('host');
        $port = (int) $input->getOption('port');
        if (!in_array($host, self::LOOPBACK, true)) {
            $io->error('The API listens on localhost only (it drives the browsers of the project): --host=127.0.0.1');
            return Command::FAILURE;
        }

        Project::setDir($this->projectDir);
        $token = ApiToken::ensure();
        $moduleDir = dirname(__DIR__, 2);
        $this->linkAssets($moduleDir, $io);
        // a cache of a previous version of the code would hide changes
        self::remove(Project::sharedDir('api/cache'));

        $url = sprintf('http://%s:%d', $host, $port);
        $io->definitionList(
            ['API' => "$url/api"],
            ['Docs' => "$url/api/docs"],
            ['Token' => Env::get(ApiToken::ENV) !== null ? ApiToken::ENV : $token . ' (' . ApiToken::file() . ')'],
        );
        $io->text('Ctrl+C stops it.');

        $env = getenv();
        unset($env[Project::ENV_SPACE]); // each request says its own
        $env['SILENT_PROJECT_DIR'] = $this->projectDir;
        $env['SILENT_API_DEBUG'] = $input->getOption('debug') ? '1' : '0';
        $env['PHP_CLI_SERVER_WORKERS'] = (string) max(1, (int) $input->getOption('workers'));

        $process = proc_open(
            // FFI is off for a web server by default: modules reach native libraries with it (endpoints of modules)
            // modules are uploaded as zip archives (POST /api/modules/install): up to ModuleInstaller::ZIP_MAX_BYTES
            // Xdebug makes a request some 4 times slower, even idle: off, unless XDEBUG_MODE asks for it (it wins over -d)
            [PHP_BINARY, '-d', 'xdebug.mode=off', '-d', 'ffi.enable=1', '-d', 'upload_max_filesize=200M', '-d', 'post_max_size=210M', '-d', 'max_execution_time=0', '-S', "$host:$port", '-t', "$moduleDir/public", "$moduleDir/public/index.php"],
            [STDIN, STDOUT, STDERR],
            $pipes,
            $this->projectDir,
            $env,
        );
        if (!is_resource($process)) {
            $io->error('Could not start php -S');
            return Command::FAILURE;
        }

        return proc_close($process) === 0 ? Command::SUCCESS : Command::FAILURE;
    }

    /** The Swagger UI assets of API Platform under public/bundles (assets:install) */
    private function linkAssets(string $moduleDir, SymfonyStyle $io): void
    {
        $source = $this->projectDir . '/vendor/api-platform/symfony/Bundle/Resources/public';
        $link = "$moduleDir/public/bundles/apiplatform";
        if (!is_dir($source)) {
            $io->warning("No $source: the docs page will have no styles (composer install?)");
            return;
        }
        if (is_link($link) || is_dir($link)) {
            return;
        }
        @mkdir(dirname($link), 0775, true);
        if (!@symlink($source, $link)) {
            $io->warning("Could not link $link: the docs page will have no styles");
        }
    }

    private static function remove(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($dir);
    }
}
