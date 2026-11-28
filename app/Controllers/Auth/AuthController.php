<?php
namespace App\Controllers\Auth;

use Core\Attributes\RateLimit;
use Core\Attributes\Router;

class AuthController {
    #[Router('/login', methods: ['GET'])]
    #[RateLimit(maxAttempts: 3, window: 60)]
    public function login() {}
}