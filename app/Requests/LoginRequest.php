<?php
namespace App\Requests;

use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;

final class LoginRequest
{
    /** Email address or username; the controller decides which column to look up by the presence of "@". */
    #[Required]
    #[Length(3, 190)]
    #[Regex('/^(?:[a-zA-Z0-9_.-]+|[^@\s]+@[^@\s]+\.[^@\s]+)$/D')]
    public string $identifier = '';

    #[Required]
    public string $password = '';
}
