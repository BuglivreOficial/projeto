<?php
namespace Tests\RateLimit;

use Core\RateLimit\BackoffPolicy;
use Core\RateLimit\FallbackRateLimiter;
use Core\RateLimit\RateLimiterInterface;
use Core\RateLimit\RateLimitResult;
use Core\RateLimit\RateLimitRule;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The fallback decorator must prefer the primary store, fall back to the secondary one and,
 * when neither answers, honour the fail-open policy instead of taking the API down.
 */
final class FallbackRateLimiterTest extends TestCase
{
    public function testUsesThePrimaryStoreWhenItAnswers(): void
    {
        $primary = new StubRateLimiter(result: RateLimitResult::allowed(5, 1, 1000));
        $fallback = new StubRateLimiter();
        $limiter = new FallbackRateLimiter($primary, $fallback, true);

        $result = $limiter->consume('k', new RateLimitRule('route', 5, 60), 1000);

        $this->assertTrue($result->allowed);
        $this->assertSame(1, $primary->calls);
        $this->assertSame(0, $fallback->calls);
    }

    public function testFallsBackWhenThePrimaryThrows(): void
    {
        $primary = new StubRateLimiter(throw: true);
        $fallback = new StubRateLimiter(result: RateLimitResult::denied(5, 1060, 60));
        $limiter = new FallbackRateLimiter($primary, $fallback, true);

        $result = $limiter->consume('k', new RateLimitRule('route', 5, 60), 1000);

        $this->assertFalse($result->allowed);
        $this->assertSame(1, $fallback->calls);
    }

    public function testSkipsAnUnavailablePrimaryWithoutConsuming(): void
    {
        $primary = new StubRateLimiter(available: false);
        $fallback = new StubRateLimiter();
        $limiter = new FallbackRateLimiter($primary, $fallback, true);

        $limiter->consume('k', new RateLimitRule('route', 5, 60), 1000);

        $this->assertSame(0, $primary->calls);
        $this->assertSame(1, $fallback->calls);
    }

    public function testFailsOpenWhenNoStoreAnswers(): void
    {
        $limiter = new FallbackRateLimiter(new StubRateLimiter(throw: true), new StubRateLimiter(throw: true), true);

        $result = $limiter->consume('k', new RateLimitRule('route', 5, 60), 1000);

        $this->assertTrue($result->allowed);
        $this->assertSame(5, $result->remaining);
    }

    public function testFailsClosedWhenConfiguredToAndNoStoreAnswers(): void
    {
        $limiter = new FallbackRateLimiter(new StubRateLimiter(throw: true), null, false);

        $result = $limiter->consume('k', new RateLimitRule('route', 5, 60), 1000);

        $this->assertFalse($result->allowed);
    }

    public function testIsAvailableWhenEitherStoreIsAvailable(): void
    {
        $unavailable = new StubRateLimiter(available: false);

        $this->assertTrue((new FallbackRateLimiter($unavailable, new StubRateLimiter(), true))->isAvailable());
        $this->assertTrue((new FallbackRateLimiter(new StubRateLimiter(), $unavailable, true))->isAvailable());
        $this->assertFalse((new FallbackRateLimiter($unavailable, null, true))->isAvailable());
    }
}

/**
 * Configurable rate limiter double: it can answer, throw or report itself unavailable.
 */
final class StubRateLimiter implements RateLimiterInterface
{
    public int $calls = 0;

    public function __construct(
        private bool $available = true,
        private ?RateLimitResult $result = null,
        private bool $throw = false
    ) {}

    public function consume(string $key, RateLimitRule $rule, int $now, ?BackoffPolicy $backoff = null): RateLimitResult
    {
        $this->calls++;

        if ($this->throw) {
            throw new RuntimeException('backend unavailable');
        }

        return $this->result ?? RateLimitResult::allowed($rule->maxAttempts, $rule->maxAttempts, $now + $rule->window);
    }

    public function reset(string $key, RateLimitRule $rule): void {}

    public function isAvailable(): bool
    {
        return $this->available;
    }
}
