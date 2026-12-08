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
     * @return array Raw query string parameters, used to build cache keys
     */
    public function queryAll(): array
    {
        return $this->query;
    }

    /**
     * Read a query parameter as a list of values. A repeated parameter (e.g. `?category[]=1&category[]=2`)
     * arrives as an array; a lone scalar is wrapped in a single-item list. Non-scalar entries are dropped.
     * @param string $name Query parameter name
     * @return list<string> The scalar values of the parameter, empty when it is absent
     */
    public function queryList(string $name): array
    {
        $value = $this->query[$name] ?? null;

        if ($value === null) {
            return [];
        }

        $values = is_array($value) ? $value : [$value];

        return array_values(array_map(
            static fn ($item): string => (string) $item,
            array_filter($values, static fn ($item): bool => is_scalar($item))
        ));
    }

    /**
     * Build the request from the PHP superglobals.
     * @param list<string> $trustedProxies IPs or CIDR ranges of the proxies in front of the app;
     *        X-Forwarded-For is honoured only when the direct peer belongs to this list
     */
    public static function fromGlobals(array $trustedProxies = []): self
    {
        // The body is read once: it feeds both the parsed input and the raw payload kept for
        // signature checks (reading php://input twice is not reliable).
        $body = (string) file_get_contents('php://input');

        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'),
            self::resolveIp($trustedProxies),
            self::parseInput($_SERVER['CONTENT_TYPE'] ?? '', $body, $_POST),
            self::collectHeaders(),
            self::collectFiles($_FILES),
            $_GET,
            $body
        );
    }

    /**
     * Resolve the client IP, trusting X-Forwarded-For only when the direct peer is a known proxy.
     * @param list<string> $trustedProxies IPs or CIDR ranges of trusted proxies
     */
    private static function resolveIp(array $trustedProxies): string
    {
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '');

        if ($remote === '' || !self::isTrustedProxy($remote, $trustedProxies)) {
            return $remote !== '' ? $remote : 'unknown';
        }

        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '';

        if (!is_string($forwarded)) {
            return $remote;
        }

        // Walk from the closest hop to the farthest, stopping at the first address that is not a
        // trusted proxy: that is the real client, and any value it may have injected is behind us.
        foreach (array_reverse(explode(',', $forwarded)) as $candidate) {
            $ip = trim($candidate);

            if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
                continue;
            }

            if (!self::isTrustedProxy($ip, $trustedProxies)) {
                return $ip;
            }
        }

        return $remote;
    }

    /**
     * @param list<string> $trustedProxies IPs or CIDR ranges of trusted proxies
     */
    private static function isTrustedProxy(string $ip, array $trustedProxies): bool
    {
        foreach ($trustedProxies as $trusted) {
            $trusted = (string) $trusted;

            if ($trusted === $ip || self::matchesCidr($ip, $trusted)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether an IP falls inside a CIDR range such as 10.0.0.0/8.
     */
    private static function matchesCidr(string $ip, string $cidr): bool
    {
        if (!str_contains($cidr, '/')) {
            return false;
        }

        [$subnet, $bits] = explode('/', $cidr, 2);

        if (!ctype_digit($bits)) {
            return false;
        }

        $ipBinary = @inet_pton($ip);
        $subnetBinary = @inet_pton($subnet);

        if ($ipBinary === false || $subnetBinary === false || strlen($ipBinary) !== strlen($subnetBinary)) {
            return false;
        }

        $length = (int) $bits;

        if ($length > strlen($ipBinary) * 8) {
            return false;
        }

        $fullBytes = intdiv($length, 8);

        if ($fullBytes > 0 && substr($ipBinary, 0, $fullBytes) !== substr($subnetBinary, 0, $fullBytes)) {
            return false;
        }

        $remainingBits = $length % 8;

        if ($remainingBits === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainingBits)) & 0xFF;

        return (ord($ipBinary[$fullBytes]) & $mask) === (ord($subnetBinary[$fullBytes]) & $mask);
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
