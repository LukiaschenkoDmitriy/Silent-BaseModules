<?php declare(strict_types=1);

use Modules\Api\Kernel;
use Silent\Core\Env\Env;
use Silent\Core\Project;
use Symfony\Component\HttpFoundation\Request;

// php -S: files of public/ (the assets of the docs) are served as they are
if (PHP_SAPI === 'cli-server') {
    $path = (string) parse_url((string) $_SERVER['REQUEST_URI'], PHP_URL_PATH);
    if ($path !== '/' && is_file(__DIR__ . $path)) {
        return false;
    }
}

// php -S has no STDIN/STDOUT/STDERR constants, modules log to STDERR (the server output)
defined('STDERR') || define('STDERR', fopen('php://stderr', 'w'));
defined('STDOUT') || define('STDOUT', fopen('php://stdout', 'w'));

// modules/Api/public -> the project
$projectDir = getenv('SILENT_PROJECT_DIR') ?: dirname(__DIR__, 3);
require $projectDir . '/vendor/autoload.php';

Env::load($projectDir);
Project::setDir($projectDir);

$debug = in_array(strtolower((string) Env::get('SILENT_API_DEBUG', '0')), ['1', 'true', 'yes', 'on'], true);
$kernel = new Kernel($debug ? 'dev' : 'prod', $debug);
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
