<?php
namespace Core\RateLimit;

/**
 * Sink for simple rate limit counters. Recording is best-effort and must never break a request.
 */
interface RateLimitMetricsInterface
{
    /**
     * Record a request that was throttled.
     * @param string $key Counter key that was exceeded
     * @param string $route Route path that was called
     * @param string $identity Identity key of the caller (e.g. "ip:1.2.3.4")
     */
    public function blocked(string $key, string $route, string $identity): void;
}
