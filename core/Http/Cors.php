<?php
namespace Core\Http;

/**
 * Builds the CORS headers from the configuration.
 *
 * A request without an Origin header (or one whose origin is not allowed) gets no CORS header, so
 * the browser keeps applying its default same-origin policy. A wildcard origin is echoed as "*"
 * unless credentials are allowed, in which case the requesting origin is echoed back (browsers
 * reject "*" together with credentials).
 */
final class Cors
{
    /**
     * @param list<string> $allowedOrigins Origins allowed to consume the API; "*" allows any
     * @param list<string> $allowedMethods Methods advertised on a preflight request
     * @param list<string> $allowedHeaders Request headers advertised on a preflight request
     * @param bool $allowCredentials Whether the browser may send credentials (cookies, authorization)
     * @param int $maxAge Seconds the preflight result may be cached
     */
    public function __construct(
        private array $allowedOrigins = [],
        private array $allowedMethods = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'],
        private array $allowedHeaders = ['Content-Type', 'Authorization', 'Accept'],
        private bool $allowCredentials = false,
        private int $maxAge = 86400
    ) {}

    /**
     * Build the handler from the cors configuration file.
     * @param array $config Values of config/cors.php
     */
    public static function fromConfig(array $config): self
    {
        return new self(
            self::strings($config['allowed_origins'] ?? ['*']),
            self::strings($config['allowed_methods'] ?? ['GET', 'POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS']),
            self::strings($config['allowed_headers'] ?? ['Content-Type', 'Authorization', 'Accept']),
            (bool) ($config['allow_credentials'] ?? false),
            (int) ($config['max_age'] ?? 86400)
        );
    }

    /**
     * CORS headers added to every response, so the browser exposes it to the calling origin.
     * @param Request $request Incoming request
     * @return array<string, string> Headers, empty when the origin is not allowed
     */
    public function headers(Request $request): array
    {
        $origin = $this->origin($request);

        if ($origin === null) {
            return [];
        }

        $headers = [
            'Access-Control-Allow-Origin' => $origin,
            'Vary' => 'Origin',
        ];

        if ($this->allowCredentials) {
            $headers['Access-Control-Allow-Credentials'] = 'true';
        }

        return $headers;
    }

    /**
     * CORS headers answering an OPTIONS preflight request.
     * @param Request $request Incoming request
     * @return array<string, string> Headers, empty when the origin is not allowed
     */
    public function preflightHeaders(Request $request): array
    {
        $headers = $this->headers($request);

        if ($headers === []) {
            return [];
        }

        $headers['Access-Control-Allow-Methods'] = implode(', ', $this->allowedMethods);
        $headers['Access-Control-Allow-Headers'] = implode(', ', $this->allowedHeaders);
        $headers['Access-Control-Max-Age'] = (string) $this->maxAge;

        return $headers;
    }

    /**
     * Origin to echo back, or null when the request origin is not allowed.
     * @param Request $request Incoming request
     */
    private function origin(Request $request): ?string
    {
        $origin = $request->header('Origin');
        $wildcard = in_array('*', $this->allowedOrigins, true);

        if ($origin === null || $origin === '') {
            return $wildcard ? '*' : null;
        }

        if ($wildcard) {
            return $this->allowCredentials ? $origin : '*';
        }

        return in_array($origin, $this->allowedOrigins, true) ? $origin : null;
    }

    /**
     * @return list<string> Non empty values of a configuration entry
     */
    private static function strings(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $items = array_map(static fn (mixed $item): string => trim((string) $item), $value);

        return array_values(array_filter($items, static fn (string $item): bool => $item !== ''));
    }
}
