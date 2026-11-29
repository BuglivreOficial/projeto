<?php
namespace Tests\Log;

use Core\Log\Handler\HandlerInterface;
use Core\Log\Logger;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Throwable;

final class LoggerTest extends TestCase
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

    public function testWritesStructuredRecord(): void
    {
        $handler = $this->capture();
        $logger = new Logger([$handler], 'debug', 'api');

        $logger->info('Started', ['id' => 7]);

        $this->assertCount(1, $handler->records);
        $record = $handler->records[0];
        $this->assertSame('info', $record['level']);
        $this->assertSame('api', $record['channel']);
        $this->assertSame('Started', $record['message']);
        $this->assertSame(['id' => 7], $record['context']);
        $this->assertNotSame('', $record['datetime']);
    }

    public function testInterpolatesContextPlaceholders(): void
    {
        $handler = $this->capture();
        $logger = new Logger([$handler]);

        $logger->info('User {id} entered {room}', ['id' => 7, 'room' => 'lobby']);

        $this->assertSame('User 7 entered lobby', $handler->records[0]['message']);
    }

    public function testFiltersLevelsBelowTheMinimum(): void
    {
        $handler = $this->capture();
        $logger = new Logger([$handler], 'warning');

        $logger->info('ignored');
        $logger->debug('ignored');
        $logger->error('kept');

        $this->assertCount(1, $handler->records);
        $this->assertSame('error', $handler->records[0]['level']);
    }

    public function testIgnoresUnknownLevels(): void
    {
        $handler = $this->capture();
        $logger = new Logger([$handler]);

        $logger->log('verbose', 'ignored');

        $this->assertCount(0, $handler->records);
    }

    public function testExpandsExceptionContext(): void
    {
        $handler = $this->capture();
        $logger = new Logger([$handler]);

        $logger->error('Boom', ['exception' => new RuntimeException('failure')]);

        $context = $handler->records[0]['context']['exception'];
        $this->assertSame(RuntimeException::class, $context['class']);
        $this->assertSame('failure', $context['message']);
        $this->assertIsArray($context['trace']);
    }

    public function testFlushReachesEveryHandler(): void
    {
        $handler = $this->capture();
        $logger = new Logger([$handler]);

        $logger->flush();

        $this->assertSame(1, $handler->flushes);
    }

    public function testFailingHandlerDoesNotBreakLogging(): void
    {
        $throwing = new class implements HandlerInterface {
            public function handle(array $record): void
            {
                throw new RuntimeException('disk full');
            }

            public function flush(): void
            {
                throw new RuntimeException('disk full');
            }
        };

        $logger = new Logger([$throwing]);

        try {
            $logger->error('still fine');
            $logger->flush();
        } catch (Throwable $e) {
            $this->fail('Logging must not throw: ' . $e->getMessage());
        }

        $this->assertTrue(true);
    }
}
