<?php
namespace Core\Attributes;

use Attribute;
use Core\Validation\Rule;

#[Attribute(Attribute::TARGET_PROPERTY)]
class Length implements Rule
{
    /**
     * @param int $min Minimum length (inclusive)
     * @param int|null $max Maximum length (inclusive), or null for unbounded
     * @param string|null $message Custom error message
     */
    public function __construct(
        public int $min = 0,
        public ?int $max = null,
        public ?string $message = null
    ) {}

    public function check(string $field, mixed $value, bool $present): ?string
    {
        if (!$present || $value === null || $value === '') {
            return null;
        }

        $length = is_string($value) ? mb_strlen($value) : (is_array($value) ? count($value) : null);

        if ($length === null) {
            return $this->message ?? "The {$field} field must be a string.";
        }

        if ($length < $this->min || ($this->max !== null && $length > $this->max)) {
            return $this->message ?? $this->defaultMessage($field);
        }

        return null;
    }

    private function defaultMessage(string $field): string
    {
        return $this->max === null
            ? "The {$field} field must be at least {$this->min} characters."
            : "The {$field} field must be between {$this->min} and {$this->max} characters.";
    }
}
