<?php
namespace App\Requests;

use Core\Attributes\Length;
use Core\Attributes\Regex;

/**
 * Partial update: every field defaults to null and is left untouched when omitted from the body.
 */
final class UpdateCategoryRequest
{
    #[Length(1, 120)]
    public ?string $name = null;

    #[Length(1, 120)]
    #[Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D')]
    public ?string $slug = null;
}
