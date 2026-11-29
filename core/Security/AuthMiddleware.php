<?php
namespace Core\Security;

use Core\Exceptions\ForbiddenException;
use Core\Exceptions\UnauthorizedException;
use Core\Http\Request;
use UnexpectedValueException;

final class AuthMiddleware
{
    public function __construct(
        private Jwt $jwt,
        private ?TokenBlacklist $blacklist = null,
        private ?TokenVersionGuard $tokenVersion = null
    ) {}

    /**
     * Validate the bearer token of the request and return the authenticated user.
     * @param Request $request Incoming request
     * @param string[] $roles Roles allowed to reach the route; empty means any authenticated user
     * @throws UnauthorizedException When the header is missing/malformed, the token is invalid or it was revoked
     * @throws ForbiddenException When the authenticated role is not among the allowed ones
     */
    public function authenticate(Request $request, array $roles = []): AuthenticatedUser
    {
        $token = $this->bearerToken($request);

        if ($token === null) {
            throw new UnauthorizedException('Missing or malformed Authorization header.');
        }

        try {
            $claims = $this->jwt->decode($token);
        } catch (UnexpectedValueException) {
            throw new UnauthorizedException('Invalid or expired token.');
        }

        $tokenId = hash('sha256', $token);

        if ($this->blacklist !== null && $this->blacklist->isRevoked($tokenId)) {
            throw new UnauthorizedException('Token has been revoked.');
        }

        if ($this->tokenVersion !== null
            && !$this->tokenVersion->isCurrent((int) ($claims['sub'] ?? 0), (int) ($claims['ver'] ?? 0))) {
            throw new UnauthorizedException('Token is no longer valid.');
        }

        $user = new AuthenticatedUser(
            (int) ($claims['sub'] ?? 0),
            (string) ($claims['email'] ?? ''),
            (string) ($claims['role'] ?? ''),
            $tokenId,
            (int) ($claims['exp'] ?? 0)
        );

        if ($roles !== [] && !in_array($user->role, $roles, true)) {
            throw new ForbiddenException('Your role is not allowed to access this resource.');
        }

        return $user;
    }

    /**
     * @return string|null Token carried by the "Authorization: Bearer <token>" header, or null when absent
     */
    private function bearerToken(Request $request): ?string
    {
        $header = $request->header('Authorization') ?? '';

        return preg_match('/^Bearer\s+(\S+)$/i', $header, $matches) === 1 ? $matches[1] : null;
    }
}
