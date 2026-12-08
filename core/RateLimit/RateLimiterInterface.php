<?php
namespace Core\RateLimit;

/**
 * Storage-backed rate limiter. Implementations must consume an attempt atomically so that
 * concurrent requests can never bypass the limit (Lua script, APCu lock, ...).
 */
interface RateLimiterInterface
{
    /**
     * Consume one attempt for $key under $rule and report the window state.
     *
     * When $backoff is given and the limit is already exhausted, the implementation records a
     * violation and starts a progressive block inside the same atomic operation.
     * @param string $key Fully qualified counter key (already namespaced)
     * @param RateLimitRule $rule Rule being enforced
     * @param int $now Current unix timestamp, injected so the algorithm stays testable
     * @param BackoffPolicy|null $backoff Progressive blocking policy, or null to disable it
     */
    public function consume(string $key, RateLimitRule $rule, int $now, ?BackoffPolicy $backoff = null): RateLimitResult;

    /**
     * Drop every counter, block and violation of the given key.
     * @param string $key Fully qualified counter key
     * @param RateLimitRule $rule Rule whose window is being reset
     */
    public function reset(string $key, RateLimitRule $rule): void;

    /**
     * Whether the backing store is currently reachable.
     */
    public function isAvailable(): bool;
}
