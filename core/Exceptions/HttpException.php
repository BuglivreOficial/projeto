<?php
namespace Core\Exceptions;

use RuntimeException;

class HttpException extends RuntimeException
{
    /**
     * @param string $message Message sent to the client
     * @param int $status HTTP status code
     * @param mixed $errors Extra error details
     * @param array $headers Extra response headers
     */
    public function __construct(
        string $message,
        private int $status = 500,
        private mixed $errors = null,
        private array $headers = []
    ) {
        parent::__construct($message, $status);
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errors(): mixed
    {
        return $this->errors;
    }

    public function headers(): array
    {
        return $this->headers;
    }
}
