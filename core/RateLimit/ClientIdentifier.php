<?php
namespace Core\RateLimit;

use Core\Http\Request;
use Core\Security\AuthenticatedUser;

/**
 * Resolves the throttle identity of a request, in order of priority:
 * authenticated user id → API key/token → client IP (already resolved from X-Forwarded-For for
 * the trusted proxies only).
 */
final class ClientIdentifier
{
    public function __construct(private string $apiKeyHeader = 'X-Api-Key') {}

    public function identify(Request $request, ?AuthenticatedUser $user): ClientIdentity
    {
        if ($user !== null) {
            return new ClientIdentity(ClientIdentity::TYPE_USER, (string) $user->id);
        }

        $apiKey = $request->header($this->apiKeyHeader);

        if (is_string($apiKey) && $apiKey !== '') {
            return new ClientIdentity(ClientIdentity::TYPE_API_KEY, $apiKey);
        }

        return new ClientIdentity(ClientIdentity::TYPE_IP, $request->ip);
    }
}
