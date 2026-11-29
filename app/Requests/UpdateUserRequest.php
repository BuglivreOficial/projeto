<?php
namespace App\Requests;

use App\Models\User;
use Core\Attributes\Email;
use Core\Attributes\In;
use Core\Attributes\Length;
use Core\Attributes\Regex;

/**
 * Partial update: every field defaults to null and is left untouched when omitted from the body.
 */
final class UpdateUserRequest
{
    #[Length(1, 120)]
    public ?string $name = null;

    #[Length(3, 30)]
    #[Regex('/^[a-zA-Z0-9_.-]+$/D')]
    public ?string $username = null;

    #[Email]
    public ?string $email = null;

    #[Length(8)]
    public ?string $password = null;

    /** Access level granted by the administrator. */
    #[In(User::ROLES)]
    public ?string $role = null;
}
