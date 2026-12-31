<?php declare(strict_types=1);

namespace Modules\Crm\Api;

use Modules\Api\Endpoint\AsEndpoint;
use Modules\Api\ModuleActionCatalog;
use Modules\Crm\Integrations;
use Symfony\Component\HttpFoundation\Request;

/**
 * How a text of an action will look, by its module (Adapter::preview()): {"action": "telegram.send",
 * "params": {...}} → {html} (null: the module has no preview)
 */
#[AsEndpoint('/preview', methods: ['POST'], summary: 'How a text of a module action will look: {action, params} → {html}')]
final class Preview
{
    /** @return array{html: ?string} */
    public function __invoke(Request $request): array
    {
        $body = json_decode($request->getContent() ?: '{}', true);
        if (!is_array($body) || !is_string($body['action'] ?? null)) {
            throw new \InvalidArgumentException('{"action": "module.action", "params": {...}}');
        }
        $definition = ModuleActionCatalog::get($body['action']);
        $adapter = Integrations::adapterOf($definition->module);
        $params = is_array($body['params'] ?? null) ? $body['params'] : [];

        return ['html' => $adapter?->preview($definition->name, $params)];
    }
}
