<?php declare(strict_types=1);

namespace Modules\Api\Action;

/**
 * What an action gives to the steps after it: a value of its result (path: where in it, '' for the
 * whole result), that a later step of a scenario can take as a param.
 */
final class ActionOutput
{
    public const STRING = 'string';
    public const NUMBER = 'number';
    public const INTEGER = 'integer';
    public const BOOLEAN = 'boolean';
    /** A window handle */
    public const WINDOW = 'window';
    /** items: the type of its items */
    public const LIST = 'list';
    public const OBJECT = 'object';
    public const ANY = 'any';

    public function __construct(
        public readonly string $name,
        public readonly string $type,
        public readonly string $label,
        public readonly string $path = '',
        public readonly ?string $description = null,
        public readonly ?string $items = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter(get_object_vars($this), static fn (mixed $v): bool => $v !== null);
    }
}
