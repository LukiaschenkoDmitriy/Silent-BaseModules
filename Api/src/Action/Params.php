<?php declare(strict_types=1);

namespace Modules\Api\Action;

use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/** The fields of a request for an action, read with the checks the action needs */
final class Params
{
    /** @param array<string, mixed> $values */
    public function __construct(private readonly array $values) {}

    public static function of(?object $input): self
    {
        return new self($input === null ? [] : get_object_vars($input));
    }

    public function string(string $field): string
    {
        $value = $this->values[$field] ?? null;
        if (!is_string($value) || $value === '') {
            throw new BadRequestHttpException("This action needs \"$field\"");
        }

        return $value;
    }

    public function optionalString(string $field, ?string $default = null): ?string
    {
        $value = $this->values[$field] ?? null;

        return is_string($value) && $value !== '' ? $value : $default;
    }

    public function number(string $field): float
    {
        $value = $this->values[$field] ?? null;
        if (!is_int($value) && !is_float($value)) {
            throw new BadRequestHttpException("This action needs \"$field\" (a number)");
        }

        return (float) $value;
    }

    public function optionalNumber(string $field): ?float
    {
        $value = $this->values[$field] ?? null;

        return is_int($value) || is_float($value) ? (float) $value : null;
    }

    public function bool(string $field, bool $default = false): bool
    {
        $value = $this->values[$field] ?? $default;
        // "false", "0", "no", "off" (a text from a form, a template) are false
        if (is_string($value)) {
            $text = strtolower(trim($value));

            return $text !== '' && !in_array($text, ['false', '0', 'no', 'off', 'null'], true);
        }

        return (bool) $value;
    }

    /** @return array<mixed> */
    public function list(string $field): array
    {
        return (array) ($this->values[$field] ?? []);
    }
}
