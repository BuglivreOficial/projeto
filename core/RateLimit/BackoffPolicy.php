<?php
namespace Core\RateLimit;

/**
 * Progressive blocking (escalating backoff) applied when a client keeps hitting a limit.
 *
 * Each consecutive violation earns a longer block: the Nth violation uses the Nth step of
 * $steps (the last step repeats for every further violation).
 */
final class BackoffPolicy
{
    /**
     * @param int[] $steps Block duration in seconds, indexed by reincidence (1st, 2nd, ...)
     * @param int $violationTtl Seconds the violation counter is kept before it resets
     */
    public function __construct(
        public readonly array $steps,
        public readonly int $violationTtl = 3600
    ) {}

    public function enablesBlocking(): bool
    {
        return $this->steps !== [] && max($this->steps) > 0;
    }

    /**
     * Block duration for the given violation number (1-based).
     * @param int $violations Consecutive violations recorded so far
     */
    public function durationFor(int $violations): int
    {
        if ($this->steps === []) {
            return 0;
        }

        $index = min(max($violations, 1), count($this->steps)) - 1;

        return max(0, $this->steps[$index]);
    }
}
