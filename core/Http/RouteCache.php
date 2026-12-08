<?php
namespace Core\Http;

final class RouteCache
{
    /**
     * @param string $file Absolute path of the cache file
     */
    public function __construct(private string $file) {}

    /**
     * Return the cached route data while its signature still matches.
     * @param string $signature Fingerprint of the controller files
     * @return array|null Route data, or null when the cache is missing or stale
     */
    public function get(string $signature): ?array
    {
        if (!is_file($this->file)) {
            return null;
        }

        $cached = require $this->file;

        return is_array($cached) && ($cached['signature'] ?? null) === $signature
            ? $cached['routes']
            : null;
    }

    /**
     * Return the cached route data without validating it, for a deployment that
     * trusts cache/routes.php as-is (no filesystem scan on every request).
     * @return array|null Route data, or null when the cache is missing
     */
    public function read(): ?array
    {
        if (!is_file($this->file)) {
            return null;
        }

        $cached = require $this->file;

        return is_array($cached) && isset($cached['routes']) ? $cached['routes'] : null;
    }

    /**
     * Drop the cache file so the next load rebuilds it.
     */
    public function clear(): void
    {
        if (is_file($this->file)) {
            @unlink($this->file);
        }
    }

    /**
     * Persist the route data together with the signature that produced it.
     * @param string $signature Fingerprint of the controller files
     * @param array $routes Route data produced by RouteCollection::toArray()
     */
    public function put(string $signature, array $routes): void
    {
        $directory = dirname($this->file);

        if (!is_dir($directory)) {
            mkdir($directory, 0777, true);
        }

        file_put_contents(
            $this->file,
            '<?php return ' . var_export(['signature' => $signature, 'routes' => $routes], true) . ';',
            LOCK_EX
        );
    }
}
