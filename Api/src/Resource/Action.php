<?php declare(strict_types=1);

namespace Modules\Api\Resource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use Modules\Api\Action\ActionField;
use Modules\Api\State\ActionProvider;

/**
 * An action a session can run (POST /sessions/{id}/steps with action and its fields), described
 * so that a client builds its form from it: GET /actions lists them in order.
 */
#[ApiResource(
    shortName: 'Action',
    operations: [
        new GetCollection(uriTemplate: '/actions', description: 'Every action of POST /sessions/{id}/steps with its fields', provider: ActionProvider::class),
        new Get(
            uriTemplate: '/actions/{name}',
            requirements: ['name' => '[a-z]+(?:\.[a-z]+)?'],
            description: 'An action by its name: navigation.navigate, element.click, wait, ...',
            provider: ActionProvider::class,
        ),
    ],
)]
final class Action
{
    /** @param list<ActionField> $fields */
    public function __construct(
        /** category.action, what the step sends as action */
        #[ApiProperty(identifier: true)]
        public string $name = '',
        /** navigation, element, mouse, keyboard, script, window, wait */
        public string $category = '',
        public string $label = '',
        public string $description = '',
        /** The fields it reads: {name, type, label, required, description, example, options, default, min, max} */
        public array $fields = [],
        /** What the result of the step holds, null when it is always null */
        public ?string $returns = null,
        /** What a later step can take from its result: {name, type, label, path, description, items} */
        public array $outputs = [],
    ) {}
}
