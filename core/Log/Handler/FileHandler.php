<?php
namespace Core\Log\Handler;

use RuntimeException;

/**
 * Appends one JSON line per record to a daily file named
 * "<channel>-YYYY-MM-DD.log" inside the configured directory.
 *
 * The stream stays open between records (flushed at the end of the request),
 * so a burst of records costs a single file handle.
 */
final class FileHandler implements HandlerInterface
{
    /** @var resource|null */
    private $stream = null;

    private string $path = '';

    /**
     * @param string $directory Directory holding the daily files
     * @param string $channel File name prefix
     */
    public function __construct(private string $directory, private string $channel = 'app') {}

    public function handle(array $record): void
    {
        $line = json_encode($record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if ($line === false) {
            $line = json_encode([
                'datetime' => date('c'),
                'channel' => $this->channel,
                'level' => $record['level'] ?? 'error',
                'message' => 'Unable to encode the log record.',
                'context' => [],
            ]);
        }

        fwrite($this->stream(), $line . PHP_EOL);
    }

    public function flush(): void
    {
        if (is_resource($this->stream)) {
            fclose($this->stream);
        }

        $this->stream = null;
        $this->path = '';
    }

    /**
     * @return resource Open append stream for the current day
     */
    private function stream()
    {
        $path = $this->pathForToday();

        if (is_resource($this->stream) && $path === $this->path) {
            return $this->stream;
        }

        if (is_resource($this->stream)) {
            fclose($this->stream);
        }

        $this->ensureDirectory();
        $stream = fopen($path, 'ab');

        if ($stream === false) {
            throw new RuntimeException('Unable to open the log file: ' . $path);
        }

        $this->stream = $stream;
        $this->path = $path;

        return $stream;
    }

    private function pathForToday(): string
    {
        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . $this->channel . '-' . date('Y-m-d') . '.log';
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory) && !mkdir($this->directory, 0775, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Unable to create the log directory: ' . $this->directory);
        }
    }
}
