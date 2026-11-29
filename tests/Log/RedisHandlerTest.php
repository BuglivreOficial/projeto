<?php
namespace Tests\Log;

use Core\Log\Handler\HandlerInterface;
use Core\Log\Handler\RedisHandler;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeRedis;

final class RedisHandlerTest extends TestCase
{
    /**
     * @return object HandlerInterface double capturing the records it receives
     */
    private function capture(): object
    {
        return new class implements HandlerInterface {
            /** @var array<int, array> */
            public array $records = [];
            public int $flushes = 0;

            public function handle(array $record): void
            {
                $this->records[] = $record;
            }

            public function flush(): void
            {
                $this->flushes++;
            }
        };
    }

    private function record(string $message): array
    {
        return ['datetime' => '2026-01-01T00:00:00+00:00', 'channel' => 'app', 'level' => 'info', 'message' => $message, 'context' => []];
    }

    public function testBuffersRecordsUntilFlush(): void
    {
        $redis = new FakeRedis();
        $inner = $this->capture();
        $handler = new RedisHandler($redis, 'logs:buffer', $inner);

        $handler->handle($this->record('one'));

        $this->assertCount(0, $inner->records);
        $this->assertCount(1, $redis->lists['logs:buffer']);

        $handler->flush();

        $this->assertCount(1, $inner->records);
        $this->assertSame('one', $inner->records[0]['message']);
        $this->assertSame(1, $inner->flushes);
        $this->assertArrayNotHasKey('logs:buffer', $redis->lists);
    }

    public function testFlushWithoutPendingRecordsDoesNothing(): void
    {
        $inner = $this->capture();
        $handler = new RedisHandler(new FakeRedis(), 'logs:buffer', $inner);

        $handler->flush();

        $this->assertCount(0, $inner->records);
        $this->assertSame(0, $inner->flushes);
    }

    public function testTrimsTheBufferToTheMaximumSize(): void
    {
        $redis = new FakeRedis();
        $handler = new RedisHandler($redis, 'logs:buffer', $this->capture(), 2);

        $handler->handle($this->record('one'));
        $handler->handle($this->record('two'));
        $handler->handle($this->record('three'));

        $this->assertCount(2, $redis->lists['logs:buffer']);
    }
}
