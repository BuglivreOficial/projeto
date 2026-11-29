<?php
namespace App\Requests;

use App\Models\User;
use Core\Attributes\Email;
use Core\Attributes\In;
use Core\Attributes\Length;
use Core\Attributes\Regex;
use Core\Attributes\Required;

final class CreateUserRequest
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

    /** Access level granted by the administrator; defaults to a regular user. */
    #[In(User::ROLES)]
    public string $role = User::ROLE_USER;
}
