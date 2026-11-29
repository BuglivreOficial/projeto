<?php
namespace Core\Log;

use Stringable;

/**
 * PSR-3 style logging contract.
 *
 * The message may carry {placeholders} that are replaced by the values of the
 * context array, e.g. log('info', 'User {id} logged in', ['id' => 7]).
 */
interface LoggerInterface
{
    public function emergency(string|Stringable $message, array $context = []): void;

    public function alert(string|Stringable $message, array $context = []): void;

    public function critical(string|Stringable $message, array $context = []): void;

    public function error(string|Stringable $message, array $context = []): void;

    public function warning(string|Stringable $message, array $context = []): void;

    public function notice(string|Stringable $message, array $context = []): void;

    public function info(string|Stringable $message, array $context = []): void;

    public function debug(string|Stringable $message, array $context = []): void;

    /**
     * Log a message at an arbitrary level.
     * @param string $level One of the levels declared by this interface
     */
    public function log(string $level, string|Stringable $message, array $context = []): void;
}
