<?php declare(strict_types=1);

namespace Modules\Api\Action;

/**
 * A field an action reads from its request, as GET /actions describes it: a client builds its form
 * from these (the type says which input, options the choices of an enum).
 */
final class ActionField
{
    public const STRING = 'string';
    /** Several lines: a script */
    public const TEXT = 'text';
    public const URL = 'url';
    public const NUMBER = 'number';
    public const INTEGER = 'integer';
    public const BOOLEAN = 'boolean';
    /** One of options */
    public const ENUM = 'enum';
    /** A JSON list */
    public const LIST = 'list';
    /** A window handle of the session: the windows of GET /sessions/{id} */
    public const WINDOW = 'window';

    /** @param ?array<string, string> $options value => label, for an enum */
    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $label,
        public readonly bool $required = false,
        public readonly ?string $description = null,
        public readonly ?string $example = null,
        public readonly ?array $options = null,
        public readonly mixed $default = null,
        public readonly int|float|null $min = null,
        public readonly int|float|null $max = null,
    ) {}
}
