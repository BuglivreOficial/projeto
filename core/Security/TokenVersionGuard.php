<?php
namespace Core\Security;

use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use Predis\Client;
use Throwable;

/**
 * Validates the "ver" claim of a JWT against the current token version of the user,
 * caching the version in Redis so authenticated requests avoid a database hit.
 *
 * The store is the source of truth; Redis only buffers it. Every bump drops the cached
 * entry, so the next request reloads the freshly incremented value. When Redis is
 * unavailable the guard falls back to the store instead of failing the request.
 */
final class TokenVersionGuard
{
    private const KEY_PREFIX = 'token-version:';
    private const CACHE_TTL = 3600;

    private LoggerInterface $logger;

    /**
     * @param Client $redis Redis client holding the cached versions
     * @param TokenVersionStore $store Persistent source of truth
     */
    public function __construct(
        private Client $redis,
        private TokenVersionStore $store,
        ?LoggerInterface $logger = null
    ) {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Build the guard from the REDIS_URL environment variable and the given store.
     */
    public static function fromEnvironment(TokenVersionStore $store, ?LoggerInterface $logger = null): self
    {
        return new self(new Client($_ENV['REDIS_URL'] ?? 'redis://127.0.0.1:6379'), $store, $logger);
    }

    /**
     * Whether the token version still matches the user's current version.
     * Unknown users (no version at all) never match.
     * @param int $userId Claim "sub" of the token
     * @param int $tokenVersion Claim "ver" of the token
     */
    public function isCurrent(int $userId, int $tokenVersion): bool
    {
        return $this->currentVersion($userId) === $tokenVersion;
    }

    /**
     * Invalidate every token issued for the user so far.
     * @param int $userId Primary key of the user
     */
    public function bump(int $userId): void
    {
        $this->store->bump($userId);

        try {
            $this->redis->del($this->key($userId));
        } catch (Throwable $exception) {
            $this->logger->warning('Could not drop the cached token version.', ['exception' => $exception]);
        }
    }

    /**
     * Read the version from the cache, falling back to the store on a miss or a Redis outage.
     */
    private function currentVersion(int $userId): ?int
    {
        $key = $this->key($userId);

        try {
            $cached = $this->redis->get($key);
        } catch (Throwable $exception) {
            $this->logger->warning('Token version cache is unavailable; reading the store.', ['exception' => $exception]);

            return $this->store->versionOf($userId);
        }

        if ($cached !== null) {
            return (int) $cached;
        }

        $version = $this->store->versionOf($userId);

        if ($version !== null) {
            try {
                $this->redis->setex($key, self::CACHE_TTL, (string) $version);
            } catch (Throwable $exception) {
                $this->logger->warning('Could not cache the token version.', ['exception' => $exception]);
            }
        }

        return $version;
    }

    private function key(int $userId): string
    {
        return self::KEY_PREFIX . $userId;
    }
}
