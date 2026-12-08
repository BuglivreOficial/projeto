<?php
namespace Core\RateLimit;

/**
 * Sliding Window Counter shared by the PHP-backed stores (APCu, in-memory).
 *
 * Two counters are kept per key: the current window and the previous one. The previous
 * window's count is weighted by how much of it still overlaps the current window, which
 * removes the burst-at-the-boundary flaw of a plain fixed window. The whole read-compute-write
 * runs inside withLock() so concurrent workers cannot slip through.
 */
abstract class SlidingWindowRateLimiter implements RateLimiterInterface
{
    final public function consume(string $key, RateLimitRule $rule, int $now, ?BackoffPolicy $backoff = null): RateLimitResult
    {
        return $this->withLock($key, function () use ($key, $rule, $now, $backoff): RateLimitResult {
            $window = $rule->window;
            $index = intdiv($now, $window);
            $currKey = $key . ':' . $index;
            $prevKey = $key . ':' . ($index - 1);
            $blockKey = $key . ':block';
            $violKey = $key . ':viol';

            $blockUntil = $this->read($blockKey, $now);

            if ($blockUntil !== null && $blockUntil > $now) {
                $retry = $blockUntil - $now;

                return RateLimitResult::denied($rule->maxAttempts, $blockUntil, $retry, true);
            }

            $curr = $this->read($currKey, $now) ?? 0;
            $prev = $this->read($prevKey, $now) ?? 0;

            $elapsed = $now % $window;
            $weight = ($window - $elapsed) / $window;
            $estimate = (int) floor($prev * $weight) + $curr;
            $resetAt = $now - $elapsed + $window;

            if ($estimate >= $rule->maxAttempts) {
                return $this->block($rule, $blockKey, $violKey, $resetAt, $now, $backoff);
            }

            $this->increment($currKey, $window * 2, $now);

            return RateLimitResult::allowed($rule->maxAttempts, $rule->maxAttempts - ($estimate + 1), $resetAt);
        });
    }

    final public function reset(string $key, RateLimitRule $rule): void
    {
        $this->withLock($key, function () use ($key, $rule): void {
            $index = intdiv(time(), $rule->window);
            $this->forget($key . ':' . $index);
            $this->forget($key . ':' . ($index - 1));
            $this->forget($key . ':block');
            $this->forget($key . ':viol');
        });
    }

    /**
     * Record a violation, escalate the block and build the denied result.
     * @param int $resetAt Unix timestamp the current window resets
     * @param int $now Current unix timestamp
     */
    private function block(
        RateLimitRule $rule,
        string $blockKey,
        string $violKey,
        int $resetAt,
        int $now,
        ?BackoffPolicy $backoff
    ): RateLimitResult {
        $retryAfter = max(0, $resetAt - $now);
        $hardBlocked = false;

        if ($backoff !== null && $backoff->enablesBlocking()) {
            $violations = $this->increment($violKey, $backoff->violationTtl, $now);
            $seconds = $backoff->durationFor($violations);

            if ($seconds > 0) {
                $this->write($blockKey, $now + $seconds, $seconds, $now);
                $retryAfter = $seconds;
                $hardBlocked = true;
            }
        }

        return RateLimitResult::denied($rule->maxAttempts, $resetAt, $retryAfter, $hardBlocked);
    }

    /**
     * Read an integer counter.
     * @return int|null Value, or null when the key is missing or already expired
     */
    abstract protected function read(string $key, int $now): ?int;

    /**
     * Increment an integer counter, creating it with the given TTL when absent.
     * @return int The value after the increment
     */
    abstract protected function increment(string $key, int $ttl, int $now): int;

    /**
     * Store an absolute integer value with a TTL.
     * @param int $value Value to store
     * @param int $ttl Lifetime in seconds
     */
    abstract protected function write(string $key, int $value, int $ttl, int $now): void;

    /**
     * Delete a key.
     */
    abstract protected function forget(string $key): void;

    /**
     * Run $operation without interleaving with other processes touching $key.
     * @param callable():mixed $operation
     * @return mixed The value returned by $operation
     */
    abstract protected function withLock(string $key, callable $operation): mixed;
}
