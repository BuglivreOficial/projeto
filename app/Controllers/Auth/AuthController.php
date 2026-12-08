<?php
namespace App\Controllers\Auth;

use App\Models\User;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\UserRepository;
use App\Requests\LoginRequest;
use App\Requests\RefreshTokenRequest;
use App\Requests\RegisterRequest;
use App\Services\EmailVerifier;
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

final class AuthController {
    /** Role assigned to every self-registered user; privileged roles are granted out of band. */
    private const DEFAULT_ROLE = 'user';

    /** Lifetime of a refresh token, in seconds (30 days). */
    private const REFRESH_TTL = 2592000;

    private UserRepository $users;
    private Jwt $jwt;
    private TokenBlacklist $blacklist;
    private RefreshTokenRepository $refreshTokens;
    private EmailVerifier $verifier;

    /**
     * Dependencies default to the real ones; optional arguments keep the controller testable.
     */
    public function __construct(
        ?UserRepository $users = null,
        ?Jwt $jwt = null,
        ?TokenBlacklist $blacklist = null,
        ?RefreshTokenRepository $refreshTokens = null,
        ?EmailVerifier $verifier = null
    ) {
        $this->users = $users ?? new UserRepository(Database::connection());
        $this->jwt = $jwt ?? Jwt::fromEnvironment();
        $this->blacklist = $blacklist ?? TokenBlacklist::fromEnvironment();
        $this->refreshTokens = $refreshTokens ?? new RefreshTokenRepository(Database::connection());
        $this->verifier = $verifier ?? EmailVerifier::fromConfig();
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

        // The address starts unverified; a confirmation token is emailed right away.
        $this->verifier->send($user);

        return Response::json($this->token($user), 201, 'User registered.');
    }

    #[Router('/login', methods: ['POST'])]
    #[RateLimit(maxAttempts: 5, window: 60, bruteForce: true)]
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

    #[Router('/auth/refresh', methods: ['POST'])]
    #[RateLimit(maxAttempts: 10, window: 60)]
    #[Validate(RefreshTokenRequest::class)]
    public function refresh(RefreshTokenRequest $request): Response {
        $hash = hash('sha256', $request->refresh_token);
        $userId = $this->refreshTokens->userIdForValidToken($hash);
        $user = $userId === null ? null : $this->users->findById($userId);

        if ($user === null) {
            throw new UnauthorizedException('Invalid refresh token.');
        }

        if ($user->isBanned()) {
            throw new ForbiddenException('This account has been banned.');
        }

        // Rotate: consume the presented token atomically; a concurrent replay of the same token
        // loses the race and is rejected, so a refresh token is truly single use.
        if (!$this->refreshTokens->deleteByHash($hash)) {
            throw new UnauthorizedException('Invalid refresh token.');
        }

        return Response::json($this->token($user), 200, 'Token refreshed.');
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
        // The refresh tokens are dropped too, so the session cannot be renewed after logging out.
        $this->refreshTokens->deleteByUser($user->id);

        return Response::json(null, 200, 'Logged out.');
    }

    /**
     * Authentication payload returned by register, login and refresh: the public user, a signed
     * access token and a fresh refresh token.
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
            'refresh_token' => $this->issueRefreshToken($user),
        ];
    }

    /**
     * Issue a single-use refresh token: only its SHA-256 hash is stored, so a leaked database
     * row cannot be replayed as a token.
     */
    private function issueRefreshToken(User $user): string {
        $token = bin2hex(random_bytes(32));

        $this->refreshTokens->create(
            $user->id,
            hash('sha256', $token),
            date('Y-m-d H:i:s', time() + self::REFRESH_TTL)
        );

        return $token;
    }
}
