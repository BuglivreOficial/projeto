<?php
namespace Core\Http;

use Core\Exceptions\HttpException;
use Core\Log\LoggerInterface;
use Core\Log\NullLogger;
use Throwable;

final class ExceptionHandler
{
    private LoggerInterface $logger;

    /**
     * @param bool $debug Expose the exception message on unexpected errors
     * @param LoggerInterface|null $logger Logger receiving the rendered error; defaults to a no-op logger
     */
    public function __construct(private bool $debug = false, ?LoggerInterface $logger = null)
    {
        $this->logger = $logger ?? new NullLogger();
    }

    /**
     * Convert any throwable into the API error envelope.
     * @param Throwable $e Thrown error
     */
    public function render(Throwable $e): Response
    {
        if ($e instanceof HttpException) {
            $level = $e->status() >= 500 ? 'error' : 'notice';
            $this->logger->log($level, $e->getMessage(), ['exception' => $e, 'status' => $e->status()]);

            return Response::error($e->getMessage(), $e->status(), $e->errors(), $e->headers());
        }

        $this->logger->error($e->getMessage(), ['exception' => $e]);

        return Response::error($this->debug ? $e->getMessage() : 'Internal Server Error', 500);
    }
}
