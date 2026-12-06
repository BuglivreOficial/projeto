<?php
namespace Core\Security;

use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use Predis\Client;
use Throwable;

final class TokenBlacklist
{
    private LoggerInterface $logger;

    /**
     * @param Client $redis Redis client holding the revoked token ids
     */
    public function __construct(private Client $redis, ?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Build the blacklist from the REDIS_URL environment variable.
     */
    public static function fromEnvironment(?LoggerInterface $logger = null): self
    {
        return new self(new Client($_ENV['REDIS_URL'] ?? 'redis://127.0.0.1:6379'), $logger);
    }

    /**
     * Revoke a token id until its own expiration, so the entry disappears with the token.
     * @param string $tokenId Opaque id of the token (hash of the compact token)
     * @param int $expiresAt Unix timestamp of the token expiration
     */
    public function revoke(string $tokenId, int $expiresAt): void
    {
        $ttl = $expiresAt - time();

        if ($ttl <= 0) {
            return;
        }

        try {
            $this->redis->setex($this->key($tokenId), $ttl, '1');
        } catch (Throwable $exception) {
            $this->logger->warning('Could not revoke the token in the blacklist.', ['exception' => $exception]);
        }
    }

    /**
     * @param string $tokenId Opaque id of the token
     * @return bool Whether the token id was revoked
     */
    public function isRevoked(string $tokenId): bool
    {
        try {
            return (int) $this->redis->exists($this->key($tokenId)) === 1;
        } catch (Throwable $exception) {
            // Fail open: the token-version check still guards mass revocation, and a Redis
            // outage must not block every authenticated request with a 500.
            $this->logger->warning('Token blacklist is unavailable; treating the token as active.', ['exception' => $exception]);

            return false;
        }
    }

    private function key(string $tokenId): string
    {
        return 'revoked-token:' . $tokenId;
    }
}
