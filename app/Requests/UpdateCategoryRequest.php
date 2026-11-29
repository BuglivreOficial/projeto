<?php
namespace App\Requests;

use Core\Attributes\Length;

/**
 * Partial update: every field defaults to null and is left untouched when omitted from the body.
 * The slug is never accepted from the client; it is derived from the name.
 */
final class UpdateCategoryRequest
{
    #[Length(1, 120)]
    public ?string $name = null;
}
