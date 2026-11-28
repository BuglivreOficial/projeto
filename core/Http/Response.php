<?php
namespace Core\Http;

class Response
{
    public function __construct(
        private mixed $data = null,
        private int $status = 200,
        private ?string $message = null,
        private mixed $errors = null,
        private array $headers = []
    ) {}

    /**
     * Create a successful JSON response.
     * @param mixed $data Payload placed under the "data" key
     * @param int $status HTTP status code
     * @param string|null $message Human readable message
     * @param array $headers Extra response headers
     */
    public static function json(mixed $data = null, int $status = 200, ?string $message = null, array $headers = []): self
    {
        return new self($data, $status, $message, null, $headers);
    }

    /**
     * Create an error JSON response.
     * @param string $message Human readable message
     * @param int $status HTTP status code
     * @param mixed $errors Validation details or error payload
     * @param array $headers Extra response headers
     */
    public static function error(string $message, int $status = 400, mixed $errors = null, array $headers = []): self
    {
        return new self(null, $status, $message, $errors, $headers);
    }

    /**
     * Send the HTTP status, the JSON header and the standard envelope body.
     */
    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        echo json_encode([
            'success' => $this->status < 400,
            'message' => $this->message,
            'data' => $this->data,
            'errors' => $this->errors,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
