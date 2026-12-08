<?php
namespace Core\RateLimit;

/**
 * Outcome of consuming one attempt of a rate limit rule.
 */
final class RateLimitResult
{
    /**
     * @param bool $allowed Whether the attempt was accepted
     * @param int $limit Attempts allowed inside the window
     * @param int $remaining Attempts left inside the window
     * @param int $resetAt Unix timestamp when the window resets
     * @param int $retryAfter Seconds the client should wait before retrying (0 when allowed)
     * @param bool $blocked Whether a progressive block (backoff) is in effect
     */
    public function __construct(
        public readonly bool $allowed,
        public readonly int $limit,
        public readonly int $remaining,
        public readonly int $resetAt,
        public readonly int $retryAfter = 0,
        public readonly bool $blocked = false
    ) {}

    public static function allowed(int $limit, int $remaining, int $resetAt): self
    {
        return new self(true, $limit, max(0, $remaining), $resetAt);
    }

    /**
     * @param int $retryAfter Seconds until the client may retry
     * @param bool $blocked Whether a hard block (progressive backoff) is in place
     */
    public static function denied(int $limit, int $resetAt, int $retryAfter, bool $blocked = false): self
    {
        return new self(false, $limit, 0, $resetAt, max(0, $retryAfter), $blocked);
    }

    /**
     * Response headers describing the applied limit, emitted on both successful and
     * throttled responses. The legacy X-RateLimit-* family and the IETF RateLimit-* family
     * are both sent so current and future clients keep working.
     * @param int|null $now Reference time used to express the IETF Reset delta (defaults to now)
     * @return array<string, string>
     */
    public function headers(?int $now = null): array
    {
        $now ??= time();
        $delta = max(0, $this->resetAt - $now);

        return [
            'X-RateLimit-Limit' => (string) $this->limit,
            'X-RateLimit-Remaining' => (string) $this->remaining,
            'X-RateLimit-Reset' => (string) $this->resetAt,
            'RateLimit-Limit' => (string) $this->limit,
            'RateLimit-Remaining' => (string) $this->remaining,
            'RateLimit-Reset' => (string) $delta,
        ];
    }
}
