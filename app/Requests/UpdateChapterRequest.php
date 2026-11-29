<?php
namespace App\Requests;

use Core\Attributes\Length;
use Core\Attributes\Regex;

/**
 * Partial update: every field defaults to null and is left untouched when omitted from the body.
 */
final class UpdateChapterRequest
{
    #[Regex('/^\d+(\.\d+)?$/', message: 'The number field must be a chapter number, e.g. 12 or 12.5.')]
    #[Length(1, 50)]
    public ?string $number = null;

    #[Length(1, 180)]
    public ?string $title = null;
}
