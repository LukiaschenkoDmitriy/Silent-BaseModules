<?php declare(strict_types=1);

namespace Modules\Api;

use ApiPlatform\Validator\Exception\ValidationException;
use Silent\Core\Module\ModuleInterface;
use Silent\Core\Module\Params\InvalidParamsException;
use Silent\Core\Module\Params\ParamsMapper;
use Silent\Core\Module\Params\ParamsSchema;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/** The typed params of modules (Module::paramsClass()) as the API shows and takes them */
final class ModuleParams
{
    /** @return ?class-string the params class of a module, null for free-form params (or a module that does not load) */
    public static function classOf(string $module): ?string
    {
        return class_exists($module) && is_subclass_of($module, ModuleInterface::class) ? $module::paramsClass() : null;
    }

    /** @return ?list<array<string, mixed>> the fields of the params, null for free-form params */
    public static function schema(string $module): ?array
    {
        $class = self::classOf($module);

        return $class !== null ? ParamsSchema::describe($class) : null;
    }

    /**
     * Params to store: checked, in their types, the keys given only. Free-form params go as they are
     *
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     * @throws ValidationException 422, a violation by param (propertyPath params.<path>)
     */
    public static function check(string $module, array $params): array
    {
        $class = self::classOf($module);
        if ($class === null) {
            return $params;
        }
        try {
            return ParamsMapper::normalize($class, $params);
        } catch (InvalidParamsException $e) {
            throw self::invalid($e, $params);
        }
    }

    /** 422 of params that do not fit: a violation by param (propertyPath params.<path>) */
    public static function invalid(InvalidParamsException $e, mixed $params): ValidationException
    {
        $violations = new ConstraintViolationList();
        foreach ($e->errors as $path => $message) {
            $violations->add(new ConstraintViolation($message, null, [], $params, $path !== '' ? "params.$path" : 'params', null));
        }

        return new ValidationException($violations);
    }

    /**
     * What the module runs with: every param (the defaults filled in), what does not fit, keys unknown
     *
     * @return array{params: ?array<string, mixed>, errors: ?array<string, string>, unknown: list<string>}
     */
    public static function effective(string $module, mixed $params): array
    {
        $class = self::classOf($module);
        if ($class === null) {
            return ['params' => is_array($params) ? $params : null, 'errors' => null, 'unknown' => []];
        }
        try {
            return ['params' => ParamsMapper::toArray(ParamsMapper::map($class, $params)), 'errors' => null, 'unknown' => ParamsMapper::unknown($class, $params)];
        } catch (InvalidParamsException $e) {
            return ['params' => null, 'errors' => $e->errors, 'unknown' => []];
        }
    }
}
