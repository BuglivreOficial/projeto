<?php
namespace Core\Security;

use Predis\Client;

final class TokenBlacklist
{
    /**
     * @param Client $redis Redis client holding the revoked token ids
     */
    public function __construct(private Client $redis) {}

    /**
     * Build the blacklist from the REDIS_URL environment variable.
     */
    public static function fromEnvironment(): self
    {
        return new self(new Client($_ENV['REDIS_URL'] ?? 'redis://127.0.0.1:6379'));
    }

    /**
     * Revoke a token id until its own expiration, so the entry disappears with the token.
     * @param string $tokenId Opaque id of the token (hash of the compact token)
     * @param int $expiresAt Unix timestamp of the token expiration
     */
    public function revoke(string $tokenId, int $expiresAt): void
    {
        $ttl = $expiresAt - time();

        if ($ttl > 0) {
            $this->redis->setex($this->key($tokenId), $ttl, '1');
        }
    }

    /**
     * @param string $tokenId Opaque id of the token
     * @return bool Whether the token id was revoked
     */
    public function isRevoked(string $tokenId): bool
    {
        return (int) $this->redis->exists($this->key($tokenId)) === 1;
    }

    private function key(string $tokenId): string
    {
        return 'revoked-token:' . $tokenId;
    }
}
