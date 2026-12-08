<?php
namespace Core\Http;

use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use Predis\Client;
use Throwable;

/**
 * Redis cache for the JSON payload of the read-heavy routes (the public catalog). It stores the
 * response "data" as JSON with a TTL, so a request that would run several MySQL queries is served
 * from memory instead. A Redis outage fails open: the request simply falls through to MySQL.
 *
 * Every entry is keyed by a generation counter: an admin write calls invalidate(), which bumps the
 * counter so all previous entries become unreachable at once (and expire on their own TTL). The
 * counter is read once per request and cached in memory.
 */
final class ResponseCache
{
    /** Redis key holding the current generation; bumping it orphans every cached entry. */
    private const VERSION_KEY = 'http-cache:version';

    private LoggerInterface $logger;

    /** Generation read from Redis, memoized for the request. */
    private ?int $version = null;

    /**
     * @param Client $redis Redis client holding the cached payloads
     */
    public function __construct(private Client $redis, ?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * @param string $key Cache key built from the request
     * @return array|null Cached payload, or null on a miss (or when Redis is unavailable)
     */
    public function get(string $key): ?array
    {
        try {
            $value = $this->redis->get($this->key($key));
        } catch (Throwable $exception) {
            $this->logger->warning('Response cache is unavailable; querying MySQL.', ['exception' => $exception]);

            return null;
        }

        if (!is_string($value)) {
            return null;
        }

        $decoded = json_decode($value, true);

        return is_array($decoded) ? $decoded : null;
    }

    /**
     * Store a payload for the given TTL, replacing any previous value.
     * @param string $key Cache key built from the request
     * @param array $data JSON-encodable response payload
     * @param int $ttl Time to live in seconds
     */
    public function put(string $key, array $data, int $ttl): void
    {
        if ($ttl <= 0) {
            return;
        }

        try {
            $this->redis->setex(
                $this->key($key),
                $ttl,
                (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            );
        } catch (Throwable $exception) {
            $this->logger->warning('Could not store the response in the cache.', ['exception' => $exception]);
        }
    }

    /**
     * Drop every cached response by moving to the next generation. Called by the Dispatcher after a
     * route flagged with #[InvalidatesCache] succeeds, so admin writes show up on the next request.
     */
    public function invalidate(): void
    {
        try {
            $this->redis->incr(self::VERSION_KEY);
        } catch (Throwable $exception) {
            $this->logger->warning('Could not invalidate the response cache.', ['exception' => $exception]);
        }

        $this->version = null;
    }

    /**
     * Cache key namespaced by the current generation, so an invalidation makes older entries unreachable.
     */
    private function key(string $key): string
    {
        return 'http-cache:' . $this->version() . ':' . md5($key);
    }

    /**
     * Current generation, read from Redis once and memoized for the request.
     * @return int Generation, defaulting to 0 when the counter was never written
     */
    private function version(): int
    {
        if ($this->version !== null) {
            return $this->version;
        }

        $value = $this->redis->get(self::VERSION_KEY);

        return $this->version = is_numeric($value) ? (int) $value : 0;
    }
}
