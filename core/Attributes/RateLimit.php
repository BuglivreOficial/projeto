<?php
namespace Core\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
class RateLimit {
    /**
     * @param int $maxAttempts Attempts allowed inside the window
     * @param int $window Window duration in seconds
     * @param array<string, int> $plans Per-plan attempt overrides (plan => maxAttempts); the matched
     *        plan's value wins over the route limit
     * @param list<array{max: int, window: int}> $windows Extra simultaneous windows, e.g. 10/segundo + 1000/hora;
     *        the request is throttled as soon as any window is exhausted
     * @param bool $bruteForce Add brute-force counters keyed by client IP and by account identifier
     */
    public function __construct(
        public int $maxAttempts = 60,
        public int $window = 60,
        public array $plans = [],
        public array $windows = [],
        public bool $bruteForce = false
    ) {}
}
