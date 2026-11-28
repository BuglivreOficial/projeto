<?php
namespace Core\Http;

final class Request
{
    public readonly string $method;
    public readonly string $path;
    public readonly string $ip;

    /**
     * @param string $method HTTP method
     * @param string $path Request path, normalized to a single leading slash and no trailing slash
     * @param string $ip Client IP address
     */
    public function __construct(string $method, string $path, string $ip)
    {
        $this->method = strtoupper($method);
        $this->path = '/' . trim($path, '/');
        $this->ip = $ip;
    }

    /**
     * Build the request from the PHP superglobals.
     */
    public static function fromGlobals(): self
    {
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            (string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/'),
            $_SERVER['REMOTE_ADDR'] ?? 'unknown'
        );
    }
}
