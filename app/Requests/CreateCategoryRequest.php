<?php
namespace App\Requests;

use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;

final class CreateCategoryRequest
{
    #[Required]
    #[Length(1, 120)]
    public string $name = '';

    #[Required]
    #[Length(1, 120)]
    #[Regex('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D')]
    public string $slug = '';
}
