<?php
namespace Core\Log\Handler;

/**
 * Destination for log records.
 *
 * A record is an associative array with the keys datetime, channel, level,
 * message and context.
 */
interface HandlerInterface
{
    /**
     * Write a single structured record to the destination.
     * @param array $record Structured log record
     */
    public function handle(array $record): void;

    /**
     * Flush any buffered record to the destination.
     */
    public function flush(): void;
}
