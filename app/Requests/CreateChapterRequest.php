<?php
namespace App\Requests;

use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;

final class CreateChapterRequest
{
    #[Required]
    #[Regex('/^\d+(\.\d+)?$/', message: 'The number field must be a chapter number, e.g. 12 or 12.5.')]
    #[Length(1, 50)]
    public string $number = '';

    #[Length(1, 180)]
    public ?string $title = null;
}
