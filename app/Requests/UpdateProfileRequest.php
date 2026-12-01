<?php
namespace App\Requests;

use Core\Attributes\Email;
use Core\Attributes\Length;
use Core\Attributes\Regex;

/**
 * Partial update of the authenticated account: every field defaults to null and is left
 * untouched when omitted. The role is never editable here, only through the admin endpoints.
 */
final class UpdateProfileRequest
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

    /** Current password, required only when a new password is sent. */
    public ?string $current_password = null;
}
