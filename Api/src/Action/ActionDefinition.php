<?php declare(strict_types=1);

namespace Modules\Api\Action;

/** An action of the catalog: what runs it (a method of Actions) and how a client asks for it */
final class ActionDefinition
{
    /**
     * @param list<ActionField> $fields
     * @param list<ActionOutput> $outputs
     */
    public function __construct(
        /** category.action */
        public readonly string $name,
        /** The method of Actions that runs it */
        public readonly string $method,
        public readonly string $label,
        public readonly string $description,
        public readonly array $fields = [],
        /** What the result of the step holds, null when it is always null */
        public readonly ?string $returns = null,
        /** What a later step can take from its result */
        public readonly array $outputs = [],
    ) {}

    public function category(): string
    {
        return explode('.', $this->name)[0];
    }
}
