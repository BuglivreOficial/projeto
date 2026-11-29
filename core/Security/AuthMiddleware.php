<?php
namespace Core\Security;

use Core\Exceptions\UnauthorizedException;
use Core\Http\Request;
use UnexpectedValueException;

final class AuthMiddleware
{
    public function __construct(
        private Jwt $jwt,
        private ?TokenBlacklist $blacklist = null
    ) {}

    /**
     * Validate the bearer token of the request and return the authenticated user.
     * @param Request $request Incoming request
     * @throws UnauthorizedException When the header is missing/malformed, the token is invalid or it was revoked
     */
    public function authenticate(Request $request): AuthenticatedUser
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

        return new AuthenticatedUser(
            (int) ($claims['sub'] ?? 0),
            (string) ($claims['email'] ?? ''),
            (string) ($claims['role'] ?? ''),
            $tokenId,
            (int) ($claims['exp'] ?? 0)
        );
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
