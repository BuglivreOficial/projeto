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
     * @param array $files Uploaded files indexed by field name
     * @param array $query Query string parameters
     * @param string $rawBody Request body exactly as it was received, before parsing (used to verify webhook signatures)
     */
    public function __construct(
        string $method,
        string $path,
        string $ip,
        private array $input = [],
        array $headers = [],
        private array $files = [],
        private array $query = [],
        private string $rawBody = ''
    ) {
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
     * @return string Request body exactly as it was received, before any parsing
     */
    public function rawBody(): string
    {
        return $this->rawBody;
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
     * @param string $name Field name the file was uploaded under
     * @return UploadedFile|null Uploaded file, or null when the field is absent
     */
    public function file(string $name): ?UploadedFile
    {
        return $this->files[$name] ?? null;
    }

    /**
     * @return array<string, UploadedFile> Uploaded files indexed by field name
     */
    public function files(): array
    {
        return $this->files;
    }

    /**
     * @param string $name Query parameter name
     * @param string|null $default Value returned when the parameter is absent or not a scalar
     * @return string|null Query parameter value
     */
    public function query(string $name, ?string $default = null): ?string
    {
        $value = $this->query[$name] ?? null;

        return is_scalar($value) ? (string) $value : $default;
    }

    /**
     * Build the request from the PHP superglobals.
     */
    public static function fromGlobals(): self
    {
        // The body is read once: it feeds both the parsed input and the raw payload kept for
        // signature checks (reading php://input twice is not reliable).
        $body = (string) file_get_contents('php://input');

        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            self::parseInput($_SERVER['CONTENT_TYPE'] ?? '', $body, $_POST),
            self::collectHeaders(),
            self::collectFiles($_FILES),
            $_GET,
            $body
        );
    }

    /**
     * Turn the $_FILES entries into uploaded file objects.
     * @param array $files $_FILES superglobal
     * @return array<string, UploadedFile> Uploaded files indexed by field name
     */
    private static function collectFiles(array $files): array
    {
        $collected = [];

        foreach ($files as $name => $file) {
            if (is_array($file) && isset($file['name']) && is_string($file['name'])) {
                $collected[$name] = UploadedFile::fromArray($file);
            }
        }

        return $collected;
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
