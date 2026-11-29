<?php
namespace Core\Log\Handler;

use Predis\Client;

/**
 * Buffers records in a Redis list so the disk is written in batches instead of
 * once per line. This keeps a burst of records (access logs, for example) from
 * hammering the file system.
 *
 * flush() drains the whole list into the wrapped handler with a single pass.
 */
final class RedisHandler implements HandlerInterface
{
    /**
     * @param Client $redis Redis client acting as the buffer
     * @param string $key List key holding the pending records
     * @param HandlerInterface $inner Destination the buffered records are flushed to
     * @param int $max Maximum number of pending records kept in the list
     */
    public function __construct(
        private Client $redis,
        private string $key,
        private HandlerInterface $inner,
        private int $max = 10000
    ) {}

    public function handle(array $record): void
    {
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($line === false) {
            return;
        }

        $this->redis->rpush($this->key, [$line]);
        $this->redis->ltrim($this->key, -$this->max, -1);
    }

    public function flush(): void
    {
        $pending = $this->redis->lrange($this->key, 0, -1);

        if ($pending === []) {
            return;
        }

        $this->redis->del($this->key);

        foreach ($pending as $line) {
            $record = json_decode((string) $line, true);

            if (is_array($record)) {
                $this->inner->handle($record);
            }
        }

        $this->inner->flush();
    }
}
