<?php
namespace Core\Http;

class Response
{
    /**
     * @param mixed $data Payload placed under the "data" key
     * @param int $status HTTP status code
     * @param string|null $message Human readable message
     * @param mixed $errors Error details placed under the "errors" key
     * @param array $headers Extra response headers
     * @param string|null $body Raw body sent as-is, bypassing the envelope (used by the API docs)
     * @param string $contentType Value of the Content-Type header
     */
    public function __construct(
        private mixed $data = null,
        private int $status = 200,
        private ?string $message = null,
        private mixed $errors = null,
        private array $headers = [],
        private ?string $body = null,
        private string $contentType = 'application/json; charset=utf-8'
    ) {}

    /**
     * Create a raw HTML response, bypassing the JSON envelope (used by the Swagger UI page).
     * @param string $html HTML body
     * @param int $status HTTP status code
     * @param array $headers Extra response headers
     */
    public static function html(string $html, int $status = 200, array $headers = []): self
    {
        return new self(null, $status, null, null, $headers, $html, 'text/html; charset=utf-8');
    }

    /**
     * Create a raw response with an explicit content type, bypassing the JSON envelope.
     * @param string $body Raw body
     * @param string $contentType Value of the Content-Type header
     * @param int $status HTTP status code
     * @param array $headers Extra response headers
     */
    public static function raw(
        string $body,
        string $contentType = 'application/json; charset=utf-8',
        int $status = 200,
        array $headers = []
    ): self {
        return new self(null, $status, null, null, $headers, $body, $contentType);
    }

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
     * @return int HTTP status code
     */
    public function status(): int
    {
        return $this->status;
    }

    /**
     * Return a copy of the response with extra headers merged in, keeping the ones already set.
     * @param array<string, string> $headers Headers to add
     */
    public function withHeaders(array $headers): self
    {
        $copy = clone $this;
        $copy->headers = array_merge($copy->headers, $headers);

        return $copy;
    }

    /**
     * @return mixed Payload placed under the "data" key
     */
    public function data(): mixed
    {
        return $this->data;
    }

    /**
     * Send the HTTP status, the content header and the body: the standard envelope, or the raw body when set.
     * A 204/304 response carries no body, as required by HTTP.
     */
    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: ' . $this->contentType);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($this->status === 204 || $this->status === 304) {
            return;
        }

        if ($this->body !== null) {
            echo $this->body;

            return;
        }

        echo json_encode([
            'success' => $this->status < 400,
            'message' => $this->message,
            'data' => $this->data,
            'errors' => $this->errors,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
