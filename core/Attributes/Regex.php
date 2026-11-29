<?php
namespace Core\Attributes;

use Attribute;
use Core\Validation\Rule;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Regex implements Rule
{
    /**
     * @param string $pattern PCRE pattern, delimiters included (e.g. /^\d+$/)
     * @param string|null $message Custom error message
     */
    public function __construct(
        public string $pattern,
        public ?string $message = null
    ) {}

    public function check(string $field, mixed $value, bool $present): ?string
    {
        if (!$present || $value === null || $value === '') {
            return null;
        }

        if (!is_string($value) || !preg_match($this->pattern, $value)) {
            return $this->message ?? "The {$field} field format is invalid.";
        }

        return null;
    }
}
