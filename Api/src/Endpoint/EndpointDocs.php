<?php declare(strict_types=1);

namespace Modules\Api\Endpoint;

use ApiPlatform\OpenApi\Factory\OpenApiFactoryInterface;
use ApiPlatform\OpenApi\Model\Operation;
use ApiPlatform\OpenApi\Model\Parameter;
use ApiPlatform\OpenApi\Model\PathItem;
use ApiPlatform\OpenApi\OpenApi;
use Symfony\Component\DependencyInjection\Attribute\AsDecorator;
use Symfony\Component\DependencyInjection\Attribute\AutowireDecorated;

/** The endpoints of the modules in /api/docs, each under the tag of its module */
#[AsDecorator('api_platform.openapi.factory')]
final class EndpointDocs implements OpenApiFactoryInterface
{
    public function __construct(#[AutowireDecorated] private readonly OpenApiFactoryInterface $decorated) {}

    public function __invoke(array $context = []): OpenApi
    {
        $openApi = ($this->decorated)($context);
        $paths = $openApi->getPaths();
        foreach (Endpoints::all() as $endpoint) {
            $path = $endpoint->path();
            $item = $paths->getPath($path) ?? new PathItem();
            preg_match_all('/\{(\w+)\}/', $path, $m);
            $parameters = array_map(static fn (string $name): Parameter => new Parameter($name, 'path', required: true, schema: ['type' => 'string']), $m[1]);
            foreach ($endpoint->attribute->methods as $method) {
                $operation = new Operation(
                    operationId: $endpoint->route() . '_' . strtolower($method),
                    tags: ['Module ' . $endpoint->moduleName],
                    responses: [(string) $endpoint->attribute->status => ['description' => 'JSON']],
                    summary: $endpoint->attribute->summary ?? '',
                    parameters: $parameters,
                );
                $item = $item->{'with' . ucfirst(strtolower($method))}($operation);
            }
            $paths->addPath($path, $item);
        }

        return $openApi;
    }
}
