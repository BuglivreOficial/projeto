<?php
namespace Tests\RateLimit;

use Core\RateLimit\BackoffPolicy;
use Core\RateLimit\InMemoryRateLimiter;
use Core\RateLimit\RateLimitRule;
use PHPUnit\Framework\TestCase;

/**
 * Exercises the sliding window counter through the in-memory store (same algorithm as the Redis
 * and APCu backends). Time is injected, so the windows are deterministic.
 */
final class SlidingWindowRateLimiterTest extends TestCase
{
    private const WINDOW = 60;

    public function testAllowsExactlyTheLimitThenDenies(): void
    {
        $limiter = new InMemoryRateLimiter();
        $rule = new RateLimitRule('route', 3, self::WINDOW);
        $now = self::alignedNow();

        $remaining = [];
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $result = $limiter->consume('bucket', $rule, $now);
            $this->assertTrue($result->allowed);
            $this->assertSame(3, $result->limit);
            $remaining[] = $result->remaining;
        }

        $this->assertSame([2, 1, 0], $remaining);

        $denied = $limiter->consume('bucket', $rule, $now);
        $this->assertFalse($denied->allowed);
        $this->assertSame(0, $denied->remaining);
        $this->assertGreaterThan(0, $denied->retryAfter);
    }

    public function testWeightsThePreviousWindowSoTheLimitIsNotReleasedAtOnce(): void
    {
        $limiter = new InMemoryRateLimiter();
        $rule = new RateLimitRule('route', 2, self::WINDOW);
        $base = self::alignedNow();

        $this->assertTrue($limiter->consume('k', $rule, $base)->allowed);
        $this->assertTrue($limiter->consume('k', $rule, $base)->allowed);
        $this->assertFalse($limiter->consume('k', $rule, $base)->allowed);

        // Still inside the same window.
        $this->assertFalse($limiter->consume('k', $rule, $base + 30)->allowed);

        // A new window starts: the previous window still counts at full weight.
        $this->assertFalse($limiter->consume('k', $rule, $base + self::WINDOW)->allowed);

        // Halfway through the new window, the previous window only weighs half: a slot frees up.
        $this->assertTrue($limiter->consume('k', $rule, $base + self::WINDOW + 30)->allowed);
    }

    public function testResetClearsEveryCounterOfTheKey(): void
    {
        $limiter = new InMemoryRateLimiter();
        $rule = new RateLimitRule('route', 2, self::WINDOW);
        $now = self::alignedNow();

        $limiter->consume('k', $rule, $now);
        $limiter->consume('k', $rule, $now);
        $this->assertFalse($limiter->consume('k', $rule, $now)->allowed);

        $limiter->reset('k', $rule);

        $this->assertTrue($limiter->consume('k', $rule, $now)->allowed);
    }

    public function testBackoffBlocksProgressivelyOnRepeatedViolations(): void
    {
        $limiter = new InMemoryRateLimiter();
        $rule = new RateLimitRule('route', 1, self::WINDOW);
        $backoff = new BackoffPolicy([10, 60]);
        $now = self::alignedNow();

        $this->assertTrue($limiter->consume('k', $rule, $now, $backoff)->allowed);

        $first = $limiter->consume('k', $rule, $now, $backoff);
        $this->assertFalse($first->allowed);
        $this->assertTrue($first->blocked);
        $this->assertSame(10, $first->retryAfter);

        // While the block is active the request stays denied without recording a new violation.
        $during = $limiter->consume('k', $rule, $now + 5, $backoff);
        $this->assertFalse($during->allowed);
        $this->assertTrue($during->blocked);
        $this->assertSame(5, $during->retryAfter);

        // After the block expires, the next violation escalates to the second step.
        $second = $limiter->consume('k', $rule, $now + 10, $backoff);
        $this->assertFalse($second->allowed);
        $this->assertTrue($second->blocked);
        $this->assertSame(60, $second->retryAfter);
    }

    public function testRapidConsumptionNeverExceedsTheLimit(): void
    {
        $limiter = new InMemoryRateLimiter();
        $rule = new RateLimitRule('route', 50, self::WINDOW);
        $now = self::alignedNow();

        $allowed = 0;
        for ($attempt = 0; $attempt < 500; $attempt++) {
            if ($limiter->consume('hot', $rule, $now)->allowed) {
                $allowed++;
            }
        }

        $this->assertSame(50, $allowed);
    }

    /** Start of the current window, so "now % window" is 0 and time-based helpers line up. */
    private static function alignedNow(): int
    {
        return intdiv(time(), self::WINDOW) * self::WINDOW;
    }
}
