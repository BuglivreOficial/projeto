<?php
namespace Core\Security;

use Core\Exceptions\ForbiddenException;
use Core\Exceptions\UnauthorizedException;
use Core\Http\Request;
use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use UnexpectedValueException;

final class AuthMiddleware
{
    private LoggerInterface $logger;

    public function __construct(
        private Jwt $jwt,
        private ?TokenBlacklist $blacklist = null,
        private ?TokenVersionGuard $tokenVersion = null,
        ?LoggerInterface $logger = null
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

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
            $this->deny('Missing or malformed Authorization header.', 'missing_token', $request);
        }

        try {
            $claims = $this->jwt->decode($token);
        } catch (UnexpectedValueException) {
            $this->deny('Invalid or expired token.', 'invalid_token', $request);
        }

        $tokenId = hash('sha256', $token);

        if ($this->blacklist !== null && $this->blacklist->isRevoked($tokenId)) {
            $this->deny('Token has been revoked.', 'revoked_token', $request);
        }

        if ($this->tokenVersion !== null
            && !$this->tokenVersion->isCurrent((int) ($claims['sub'] ?? 0), (int) ($claims['ver'] ?? 0))) {
            $this->deny('Token is no longer valid.', 'stale_token', $request);
        }

        $user = new AuthenticatedUser(
            (int) ($claims['sub'] ?? 0),
            (string) ($claims['email'] ?? ''),
            (string) ($claims['role'] ?? ''),
            $tokenId,
            (int) ($claims['exp'] ?? 0)
        );

        if ($roles !== [] && !in_array($user->role, $roles, true)) {
            $this->logger->warning('Role not allowed to access the resource.', [
                'reason' => 'forbidden_role',
                'role' => $user->role,
                'allowed' => $roles,
                'path' => $request->path,
                'ip' => $request->ip,
            ]);

            throw new ForbiddenException('Your role is not allowed to access this resource.');
        }

        return $user;
    }

    /**
     * Log the rejection reason and abort with 401.
     * @param string $message Client facing message
     * @param string $reason Machine readable reason recorded in the log
     */
    private function deny(string $message, string $reason, Request $request): never
    {
        $this->logger->warning($message, [
            'reason' => $reason,
            'path' => $request->path,
            'ip' => $request->ip,
        ]);

        throw new UnauthorizedException($message);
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
