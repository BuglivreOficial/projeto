<?php
namespace Core\Validation;

use Core\Exceptions\ValidationException;
use ReflectionClass;
use ReflectionProperty;

final class Validator
{
    /** @var array<string, array<string, list<Rule>>> Rule set memoized by DTO class, then field */
    private static array $rules = [];

    /** @var array<string, list<string>> Public property names memoized by DTO class */
    private static array $fields = [];

    /**
     * Validate an input array against the attributes declared on the DTO public properties.
     * @param array $data Input values indexed by field
     * @param string $dto Class declaring the validation attributes on its properties
     * @return array<string, list<string>> Error messages indexed by field, empty when the input is valid
     */
    public function validate(array $data, string $dto): array
    {
        $errors = [];

        foreach (self::rules($dto) as $field => $rules) {
            foreach ($rules as $rule) {
                $message = $rule->check($field, $data[$field] ?? null, array_key_exists($field, $data));

                if ($message !== null) {
                    $errors[$field][] = $message;
                }
            }
        }

        return $errors;
    }

    /**
     * Validate the input and throw when any field fails.
     * @param array $data Input values indexed by field
     * @param string $dto Class declaring the validation attributes on its properties
     * @throws ValidationException When at least one field is invalid
     */
    public function validateOrFail(array $data, string $dto): void
    {
        $errors = $this->validate($data, $dto);

        if ($errors !== []) {
            throw new ValidationException($errors);
        }
    }

    /**
     * Validate the input, throw when any field fails, and return a DTO populated with the accepted fields.
     * @param array $data Input values indexed by field
     * @param string $dto Class declaring the validation attributes on its properties
     * @return object DTO instance carrying the validated input
     * @throws ValidationException When at least one field is invalid
     */
    public function validated(array $data, string $dto): object
    {
        $this->validateOrFail($data, $dto);

        $object = new $dto();

        foreach (self::fields($dto) as $field) {
            if (array_key_exists($field, $data)) {
                $object->{$field} = $data[$field];
            }
        }

        return $object;
    }

    /**
     * Read and memoize the public property names declared by the DTO.
     * @param string $dto Class declaring the validation attributes on its properties
     * @return list<string> Public property names
     */
    private static function fields(string $dto): array
    {
        if (isset(self::$fields[$dto])) {
            return self::$fields[$dto];
        }

        $fields = [];

        foreach ((new ReflectionClass($dto))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            if (!$property->isStatic()) {
                $fields[] = $property->getName();
            }
        }

        return self::$fields[$dto] = $fields;
    }

    /**
     * Read and memoize the rule set declared by the DTO properties, skipping any attribute that is not a Rule.
     * @param string $dto Class declaring the validation attributes on its properties
     * @return array<string, list<Rule>> Rules indexed by property name
     */
    private static function rules(string $dto): array
    {
        if (isset(self::$rules[$dto])) {
            return self::$rules[$dto];
        }

        $rules = [];

        foreach ((new ReflectionClass($dto))->getProperties(ReflectionProperty::IS_PUBLIC) as $property) {
            foreach ($property->getAttributes() as $attribute) {
                if (is_subclass_of($attribute->getName(), Rule::class)) {
                    $rules[$property->getName()][] = $attribute->newInstance();
                }
            }
        }

        return self::$rules[$dto] = $rules;
    }
}
