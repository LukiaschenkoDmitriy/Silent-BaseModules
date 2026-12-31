<?php declare(strict_types=1);

namespace Modules\Api\Endpoint;

/** An endpoint of a module (AsEndpoint) as the API serves it */
final class Endpoint
{
    public function __construct(
        /** @var class-string the module */
        public readonly string $module,
        public readonly string $moduleName,
        /** @var class-string the invokable class */
        public readonly string $class,
        public readonly AsEndpoint $attribute,
    ) {}

    /** /api/m/isolated-display/sessions/{sessionId}/vnc */
    public function path(): string
    {
        return Endpoints::PREFIX . '/' . Endpoints::slug($this->moduleName) . $this->attribute->path;
    }

    public function route(): string
    {
        return 'api_m_' . str_replace('\\', '_', strtolower($this->class));
    }
}
