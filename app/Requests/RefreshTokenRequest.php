<?php
namespace App\Requests;

use Core\Attributes\Required;

final class RefreshTokenRequest
{
    /** Refresh token handed out by register, login or a previous exchange. */
    #[Required]
    public string $refresh_token = '';
}
