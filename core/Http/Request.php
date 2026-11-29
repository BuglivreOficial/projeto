<?php
namespace Core\Http;

final class Request
{
    public readonly string $method;
    public readonly string $path;
    public readonly string $ip;

    /** @var array<string, string> Request headers indexed by lowercase name */
    private array $headers;

    /**
     * @param string $method HTTP method
     * @param string $path Request path, normalized to a single leading slash and no trailing slash
     * @param string $ip Client IP address
     * @param array $input Parsed request body (JSON payload or form fields)
     * @param array $headers Request headers, indexed by name
     */
    public function __construct(string $method, string $path, string $ip, private array $input = [], array $headers = [])
    {
        $this->method = strtoupper($method);
        $this->path = '/' . trim($path, '/');
        $this->ip = $ip;
        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    /**
     * @return array Parsed request body, empty when the request carries no input
     */
    public function input(): array
    {
        return $this->input;
    }

    /**
     * @param string $name Header name, case-insensitive
     * @return string|null Header value, or null when the header is absent
     */
    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /**
     * Build the request from the PHP superglobals.
     */
    public static function fromGlobals(): self
    {
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            self::parseInput($_SERVER['CONTENT_TYPE'] ?? '', (string) file_get_contents('php://input'), $_POST),
            self::collectHeaders()
        );
    }

    /**
     * Collect the request headers from the server environment.
     * @return array Headers indexed by name
     */
    private static function collectHeaders(): array
    {
        if (function_exists('getallheaders')) {
            $headers = getallheaders();

            if (is_array($headers)) {
                return $headers;
            }
        }

        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'HTTP_')) {
                $headers[str_replace('_', '-', substr($key, 5))] = $value;
            }
        }

        return $headers;
    }

    /**
     * Decode the request body into an array: JSON when the content type says so, form fields otherwise.
     * @param string $contentType Value of the Content-Type header
     * @param string $body Raw request body
     * @param array $form Form fields ($_POST), used for non-JSON requests
     */
    public static function parseInput(string $contentType, string $body, array $form = []): array
    {
        if (!str_contains($contentType, 'application/json')) {
            return $form;
        }

        $decoded = json_decode($body, true);

        return is_array($decoded) ? $decoded : [];
    }
}
