<?php
namespace Core\RateLimit;

/**
 * A single rate limit window: how many attempts are allowed inside a time frame.
 *
 * A route may be guarded by several rules at once (e.g. 10/segundo + 1000/hora); each rule
 * consumes its own counter and the most restrictive one decides the outcome.
 */
final class RateLimitRule
{
    /**
     * @param string $name Logical name of the rule, used to namespace its counter
     * @param int $maxAttempts Attempts allowed inside the window
     * @param int $window Window duration in seconds
     * @param string|null $keySuffix Global segment that replaces the caller identity in the counter
     *        key (e.g. an account identifier), so every IP hammering that account shares a bucket
     */
    public function __construct(
        public readonly string $name,
        public readonly int $maxAttempts,
        public readonly int $window,
        public readonly ?string $keySuffix = null
    ) {
        if ($this->maxAttempts < 1) {
            throw new \InvalidArgumentException('Rate limit maxAttempts must be greater than zero.');
        }

        if ($this->window < 1) {
            throw new \InvalidArgumentException('Rate limit window must be greater than zero.');
        }
    }

    /**
     * @param int $maxAttempts Overriding number of attempts
     */
    public function withMaxAttempts(int $maxAttempts): self
    {
        return new self($this->name, $maxAttempts, $this->window, $this->keySuffix);
    }
}
