<?php
namespace Core\Attributes;

use Attribute;
use Core\Validation\Rule;

#[Attribute(Attribute::TARGET_PROPERTY)]
class In implements Rule
{
    /**
     * @param array $values Allowed values
     * @param string|null $message Custom error message
     */
    public function __construct(
        public array $values,
        public ?string $message = null
    ) {}

    public function check(string $field, mixed $value, bool $present): ?string
    {
        if (!$present || $value === null || $value === '') {
            return null;
        }

        if (!in_array($value, $this->values, true)) {
            return $this->message ?? "The selected {$field} is invalid.";
        }

        return null;
    }
}
