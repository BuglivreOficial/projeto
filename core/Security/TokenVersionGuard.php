<?php
namespace Core\Security;

use Predis\Client;

/**
 * Validates the "ver" claim of a JWT against the current token version of the user,
 * caching the version in Redis so authenticated requests avoid a database hit.
 *
 * The store is the source of truth; Redis only buffers it. Every bump drops the cached
 * entry, so the next request reloads the freshly incremented value.
 */
final class TokenVersionGuard
{
    private const KEY_PREFIX = 'token-version:';
    private const CACHE_TTL = 3600;

    /**
     * @param Client $redis Redis client holding the cached versions
     * @param TokenVersionStore $store Persistent source of truth
     */
    public function __construct(
        private Client $redis,
        private TokenVersionStore $store
    ) {}

    /**
     * Build the guard from the REDIS_URL environment variable and the given store.
     */
    public static function fromEnvironment(TokenVersionStore $store): self
    {
        return new self(new Client($_ENV['REDIS_URL'] ?? 'redis://127.0.0.1:6379'), $store);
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
        $this->redis->del($this->key($userId));
    }

    /**
     * Read the version from the cache, falling back to the store on a miss.
     */
    private function currentVersion(int $userId): ?int
    {
        $key = $this->key($userId);
        $cached = $this->redis->get($key);

        if ($cached !== null) {
            return (int) $cached;
        }

        $version = $this->store->versionOf($userId);

        if ($version !== null) {
            $this->redis->setex($key, self::CACHE_TTL, (string) $version);
        }

        return $version;
    }

    private function key(int $userId): string
    {
        return self::KEY_PREFIX . $userId;
    }
}
