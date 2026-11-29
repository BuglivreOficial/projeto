<?php
namespace App\Controllers\Auth;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Requests\LoginRequest;
use App\Requests\RegisterRequest;
use Core\Attributes\Auth;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Attributes\Validate;
use Core\Database\Database;
use Core\Exceptions\ConflictException;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\UnauthorizedException;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;
use Core\Security\Jwt;
use Core\Security\TokenBlacklist;

class AuthController {
    /** Role assigned to every self-registered user; privileged roles are granted out of band. */
    private const DEFAULT_ROLE = 'user';

    private UserRepository $users;
    private Jwt $jwt;
    private TokenBlacklist $blacklist;

    /**
     * Dependencies default to the real ones; optional arguments keep the controller testable.
     */
    public function __construct(?UserRepository $users = null, ?Jwt $jwt = null, ?TokenBlacklist $blacklist = null) {
        $this->users = $users ?? new UserRepository(Database::connection());
        $this->jwt = $jwt ?? Jwt::fromEnvironment();
        $this->blacklist = $blacklist ?? TokenBlacklist::fromEnvironment();
    }

    #[Router('/register', methods: ['POST'])]
    #[RateLimit(maxAttempts: 5, window: 60)]
    #[Validate(RegisterRequest::class)]
    public function register(RegisterRequest $request): Response {
        if ($this->users->findByEmail($request->email) !== null) {
            throw new ConflictException('The email is already registered.');
        }

        if ($this->users->findByUsername($request->username) !== null) {
            throw new ConflictException('The username is already taken.');
        }

        $user = $this->users->create(
            $request->name,
            $request->username,
            $request->email,
            password_hash($request->password, PASSWORD_DEFAULT),
            self::DEFAULT_ROLE
        );

        return Response::json($this->token($user), 201, 'User registered.');
    }

    #[Router('/login', methods: ['POST'])]
    #[RateLimit(maxAttempts: 5, window: 60)]
    #[Validate(LoginRequest::class)]
    public function login(LoginRequest $request): Response {
        $user = str_contains($request->identifier, '@')
            ? $this->users->findByEmail($request->identifier)
            : $this->users->findByUsername($request->identifier);

        if ($user === null || !password_verify($request->password, $user->passwordHash)) {
            throw new UnauthorizedException('Invalid credentials.');
        }

        if ($user->isBanned()) {
            throw new ForbiddenException('This account has been banned.');
        }

        return Response::json($this->token($user), 200, 'Login successful.');
    }

    #[Router('/me', methods: ['GET'])]
    #[Auth]
    public function me(AuthenticatedUser $user): Response {
        return Response::json($user->toArray(), 200, 'Authenticated.');
    }

    #[Router('/logout', methods: ['POST'])]
    #[Auth]
    public function logout(AuthenticatedUser $user): Response {
        $this->blacklist->revoke($user->tokenId, $user->expiresAt);

        return Response::json(null, 200, 'Logged out.');
    }

    /**
     * Authentication payload returned by register and login: the public user plus a signed token.
     */
    private function token(User $user): array {
        return [
            'user' => $user->toArray(),
            'token' => $this->jwt->encode([
                'sub' => (string) $user->id,
                'email' => $user->email,
                'role' => $user->role,
                'ver' => $user->tokenVersion,
            ]),
        ];
    }
}
