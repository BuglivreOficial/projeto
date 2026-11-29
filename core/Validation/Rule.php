<?php
namespace Core\Validation;

interface Rule
{
    /**
     * Validate a single field value.
     * @param string $field Field name
     * @param mixed $value Field value, or null when the field is absent from the input
     * @param bool $present Whether the field exists in the input
     * @return string|null Error message, or null when the value passes the rule
     */
    public function check(string $field, mixed $value, bool $present): ?string;
}
