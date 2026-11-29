<?php
namespace Tests\Log;

use Core\Log\Handler\FileHandler;
use PHPUnit\Framework\TestCase;

final class FileHandlerTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'projeto-logs-' . uniqid();
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . DIRECTORY_SEPARATOR . '*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->directory);
    }

    private function record(string $message): array
    {
        return ['datetime' => '2026-01-01T00:00:00+00:00', 'channel' => 'app', 'level' => 'info', 'message' => $message, 'context' => []];
    }

    public function testWritesOneJsonLinePerRecordToTheDailyFile(): void
    {
        $handler = new FileHandler($this->directory, 'app');

        $handler->handle($this->record('first'));
        $handler->handle($this->record('second'));
        $handler->flush();

        $file = $this->directory . DIRECTORY_SEPARATOR . 'app-' . date('Y-m-d') . '.log';
        $this->assertFileExists($file);

        $lines = array_values(array_filter(explode(PHP_EOL, (string) file_get_contents($file))));
        $this->assertCount(2, $lines);
        $this->assertSame('first', json_decode($lines[0], true)['message']);
        $this->assertSame('second', json_decode($lines[1], true)['message']);
    }

    public function testCreatesTheDirectoryOnDemand(): void
    {
        $handler = new FileHandler($this->directory . DIRECTORY_SEPARATOR . 'nested');

        $handler->handle($this->record('hi'));
        $handler->flush();

        $this->assertDirectoryExists($this->directory . DIRECTORY_SEPARATOR . 'nested');
    }

    public function testKeepsAppendingAfterAFlush(): void
    {
        $handler = new FileHandler($this->directory, 'app');

        $handler->handle($this->record('one'));
        $handler->flush();
        $handler->handle($this->record('two'));
        $handler->flush();

        $file = $this->directory . DIRECTORY_SEPARATOR . 'app-' . date('Y-m-d') . '.log';
        $lines = array_values(array_filter(explode(PHP_EOL, (string) file_get_contents($file))));
        $this->assertCount(2, $lines);
    }
}
