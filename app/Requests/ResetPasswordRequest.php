<?php
namespace App\Requests;

use Core\Attributes\Length;
use Core\Attributes\Required;

final class ResetPasswordRequest
{
    #[Required]
    public string $token = '';

    #[Required]
    #[Length(8)]
    public string $password = '';
}
