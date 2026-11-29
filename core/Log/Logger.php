<?php
namespace Core\Log;

use Core\Log\Handler\HandlerInterface;
use Predis\Client;
use Stringable;
use Throwable;

/**
 * PSR-3 style logger. It filters records by level, interpolates the message
 * placeholders and forwards one structured record to every handler.
 *
 * A failing handler never breaks the request: exceptions raised while writing
 * are swallowed, so logging stays best-effort.
 */
final class Logger extends AbstractLogger
{
    /** Level name to severity; a lower number is more severe. */
    private const LEVELS = [
        'emergency' => 0,
        'alert' => 1,
        'critical' => 2,
        'error' => 3,
        'warning' => 4,
        'notice' => 5,
        'info' => 6,
        'debug' => 7,
    ];

    /**
     * @param HandlerInterface[] $handlers Destinations receiving each record
     * @param string $minimumLevel Least severe level that is kept
     * @param string $channel Name written on every record
     */
    public function __construct(
        private array $handlers = [],
        private string $minimumLevel = 'debug',
        private string $channel = 'app'
    ) {}

    /**
     * Build the logger from config/logging.php, optionally buffering records in Redis.
     * @param array $config Values from config/logging.php
     * @param Client|null $redis Redis client used when the buffer is enabled
     */
    public static function fromConfig(array $config, ?Client $redis = null): self
    {
        $file = new Handler\FileHandler(
            (string) ($config['directory'] ?? dirname(__DIR__, 2) . '/storage/logs'),
            (string) ($config['channel'] ?? 'app')
        );

        if (($config['redis_buffer'] ?? false) && $redis !== null) {
            $handlers = [new Handler\RedisHandler(
                $redis,
                (string) ($config['redis_key'] ?? 'logs:buffer'),
                $file,
                (int) ($config['redis_max'] ?? 10000)
            )];
        } else {
            $handlers = [$file];
        }

        return new self($handlers, (string) ($config['level'] ?? 'debug'), (string) ($config['channel'] ?? 'app'));
    }

    public function log(string $level, string|Stringable $message, array $context = []): void
    {
        $level = strtolower($level);

        if (!isset(self::LEVELS[$level]) || self::LEVELS[$level] > $this->threshold()) {
            return;
        }

        $record = [
            'datetime' => date('c'),
            'channel' => $this->channel,
            'level' => $level,
            'message' => $this->interpolate((string) $message, $context),
            'context' => $this->normalize($context),
        ];

        foreach ($this->handlers as $handler) {
            try {
                $handler->handle($record);
            } catch (Throwable) {
                // Logging must never break the request.
            }
        }
    }

    /**
     * Flush every handler, closing open streams and draining any buffer.
     */
    public function flush(): void
    {
        foreach ($this->handlers as $handler) {
            try {
                $handler->flush();
            } catch (Throwable) {
                // A failing handler is ignored, as in log().
            }
        }
    }

    /**
     * @return int Severity of the configured minimum level; unknown levels default to debug
     */
    private function threshold(): int
    {
        return self::LEVELS[strtolower($this->minimumLevel)] ?? self::LEVELS['debug'];
    }

    /**
     * Replace the {placeholders} of the message with the matching context values.
     * @param array $context Context values
     */
    private function interpolate(string $message, array $context): string
    {
        $replace = [];

        foreach ($context as $key => $value) {
            if (is_string($value) || is_int($value) || is_float($value) || $value instanceof Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            } elseif (is_bool($value)) {
                $replace['{' . $key . '}'] = $value ? 'true' : 'false';
            }
        }

        return strtr($message, $replace);
    }

    /**
     * Turn context values into JSON-serializable data, expanding exceptions.
     * @param array $context Context values
     */
    private function normalize(array $context): array
    {
        foreach ($context as $key => $value) {
            if ($value instanceof Throwable) {
                $context[$key] = [
                    'class' => $value::class,
                    'message' => $value->getMessage(),
                    'file' => $value->getFile(),
                    'line' => $value->getLine(),
                    'trace' => explode("\n", $value->getTraceAsString()),
                ];
            }
        }

        return $context;
    }
}
