<?php
namespace Core\Attributes;

use Attribute;
use Core\Validation\Rule;

#[Attribute(Attribute::TARGET_PROPERTY)]
class IsArray implements Rule
{
    public function __construct(public ?string $message = null) {}

    public function check(string $field, mixed $value, bool $present): ?string
    {
        if (!$present || $value === null || $value === '') {
            return null;
        }

        if (!is_array($value)) {
            return $this->message ?? "The {$field} field must be an array.";
        }

        return null;
    }
}
