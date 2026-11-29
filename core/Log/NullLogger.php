<?php
namespace Core\Log;

use Stringable;

/**
 * Logger that discards every record. Used as the default dependency so classes
 * stay usable (and testable) without a real logger wired in.
 */
final class NullLogger extends AbstractLogger
{
    public function log(string $level, string|Stringable $message, array $context = []): void
    {
        // Intentionally empty: nothing is written.
    }
}
