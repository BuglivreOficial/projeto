<?php
namespace App\Requests;

use Core\Attributes\Required;

final class VerifyEmailRequest
{
    /** Plain confirmation token delivered by email. */
    #[Required]
    public string $token = '';
}
