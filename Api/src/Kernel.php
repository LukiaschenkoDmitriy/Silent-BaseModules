<?php declare(strict_types=1);

namespace Modules\Api;

use ApiPlatform\Symfony\Bundle\ApiPlatformBundle;
use Modules\Api\Endpoint\EndpointListener;
use Modules\Api\Endpoint\Endpoints;
use Silent\Core\Project;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\TwigBundle\TwigBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * The Symfony kernel of the API, apart from the Setups: it reads the grid, the database of the modules
 * and the Setups of the project (Project::dir()) the way bin/silent does.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new TwigBundle();
        yield new ApiPlatformBundle();
    }

    /** The module directory: its src/ and public/ */
    public function getProjectDir(): string
    {
        return dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        // the endpoints of the modules are in the routes: a cache of its own for each set of them
        return Project::sharedDir('api/cache/' . $this->environment . '-' . Endpoints::fingerprint());
    }

    public function getLogDir(): string
    {
        return Project::sharedDir('api/log');
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => hash('sha256', 'silent-api' . (ApiToken::get() ?? '')),
            'http_method_override' => false,
            'serializer' => ['enabled' => true],
            'property_info' => ['enabled' => true],
            'router' => ['utf8' => true],
        ]);
        $container->extension('twig', []);
        $container->extension('api_platform', [
            'title' => 'Silent API',
            'description' => 'Sessions, modules and Setups of the project; a session step by step. Authorization: Bearer <token>.',
            'version' => '1.0.0',
            'mapping' => ['paths' => [__DIR__ . '/Resource']],
            'formats' => [
                'json' => ['application/json'],
                'jsonld' => ['application/ld+json'],
            ],
            'patch_formats' => [
                'json' => ['application/merge-patch+json', 'application/json'],
            ],
            'docs_formats' => [
                'jsonopenapi' => ['application/vnd.openapi+json'],
                'jsonld' => ['application/ld+json'],
                'html' => ['text/html'],
            ],
            'defaults' => [
                'stateless' => true,
                'normalization_context' => ['skip_null_values' => false],
                'cache_headers' => ['vary' => ['Authorization', 'Origin']],
            ],
            // "Authorize" in the docs asks for the token alone and sends Authorization: Bearer <token>
            'swagger' => [
                'http_auth' => ['bearer' => ['scheme' => 'bearer', 'bearerFormat' => 'token']],
            ],
        ]);

        $services = $container->services();
        $services->defaults()->autowire()->autoconfigure();
        $services->load('Modules\\Api\\', __DIR__ . '/')
            ->exclude([__DIR__ . '/Kernel.php', __DIR__ . '/Api.php', __DIR__ . '/Command', __DIR__ . '/Resource', __DIR__ . '/Endpoint/AsEndpoint.php', __DIR__ . '/Endpoint/Endpoint.php', __DIR__ . '/Endpoint/Endpoints.php']);

        // the endpoints of the modules (AsEndpoint): controllers, autowired
        foreach (Endpoints::all() as $endpoint) {
            $services->set($endpoint->class)->public()->tag('controller.service_arguments');
        }
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('.', 'api_platform')->prefix('/api');
        $routes->import(__DIR__ . '/Controller', 'attribute');
        foreach (Endpoints::all() as $endpoint) {
            $routes->add($endpoint->route(), $endpoint->path())
                ->controller($endpoint->class)
                ->methods($endpoint->attribute->methods)
                ->defaults([EndpointListener::ATTR => $endpoint->module, '_silent_status' => $endpoint->attribute->status]);
        }
    }
}
