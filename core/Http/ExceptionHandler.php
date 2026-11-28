<?php
namespace Core\Http;

use Core\Exceptions\HttpException;
use Throwable;

final class ExceptionHandler
{
    /**
     * @param bool $debug Expose the exception message on unexpected errors
     */
    public function __construct(private bool $debug = false) {}

    /**
     * Convert any throwable into the API error envelope.
     * @param Throwable $e Thrown error
     */
    public function render(Throwable $e): Response
    {
        if ($e instanceof HttpException) {
            return Response::error($e->getMessage(), $e->status(), $e->errors(), $e->headers());
        }

        return Response::error($this->debug ? $e->getMessage() : 'Internal Server Error', 500);
    }
}
