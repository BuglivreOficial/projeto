<?php
namespace Core\RateLimit;

use Predis\Client;
use Throwable;

/**
 * Counts throttled requests in Redis: a global total plus a per-route total. Both are plain
 * monotonic counters ("rate-limit:blocked" and "rate-limit:blocked:<route>"). Failures are
 * swallowed because metrics must never affect the response.
 */
final class RedisRateLimitMetrics implements RateLimitMetricsInterface
{
    public function __construct(
        private Client $client,
        private string $prefix = 'rate-limit:blocked'
    ) {}

    public function blocked(string $key, string $route, string $identity): void
    {
        try {
            $this->client->incr($this->prefix);
            $this->client->incr($this->prefix . ':' . $route);
        } catch (Throwable) {
            // Best-effort only.
        }
    }
}
