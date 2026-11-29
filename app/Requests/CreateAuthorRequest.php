<?php
namespace App\Requests;

use Core\Attributes\Length;
use Core\Attributes\Required;

final class CreateAuthorRequest
{
    #[Required]
    #[Length(1, 120)]
    public string $name = '';
}
