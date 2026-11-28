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
