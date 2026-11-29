<?php
namespace Core\Attributes;

use Attribute;
use Core\Validation\Rule;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Email implements Rule
{
    public function __construct(public ?string $message = null) {}

    public function check(string $field, mixed $value, bool $present): ?string
    {
        if (!$present || $value === null || $value === '') {
            return null;
        }

        if (!is_string($value) || filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
            return $this->message ?? "The {$field} field must be a valid email address.";
        }

        return null;
    }
}
