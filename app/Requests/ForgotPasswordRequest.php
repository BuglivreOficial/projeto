<?php
namespace App\Requests;

use Core\Attributes\Email;
use Core\Attributes\Required;

final class ForgotPasswordRequest
{
    #[Required]
    #[Email]
    public string $email = '';
}
