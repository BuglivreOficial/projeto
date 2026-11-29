<?php
namespace App\Requests;

use Core\Attributes\Email;
use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;

final class RegisterRequest
{
    #[Required]
    #[Length(1, 120)]
    public string $name = '';

    #[Required]
    #[Length(3, 30)]
    #[Regex('/^[a-zA-Z0-9_.-]+$/D')]
    public string $username = '';

    #[Required]
    #[Email]
    public string $email = '';

    #[Required]
    #[Length(8)]
    public string $password = '';
}
