<?php
namespace Core\Attributes;

use Attribute;
use Core\Validation\Rule;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Required implements Rule
{
    public function __construct(public ?string $message = null) {}

    public function check(string $field, mixed $value, bool $present): ?string
    {
        if (!$present || $value === null || $value === '' || $value === []) {
            return $this->message ?? "The {$field} field is required.";
        }

        return null;
    }
}
