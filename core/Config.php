<?php
namespace Core;

final class Config
{
    private function __construct(private array $items) {}

    /**
     * Load every PHP file of the directory, keyed by its file name.
     *
     * When a cache file is given the consolidated array is written once and then
     * reused, so a request no longer globs and re-requires every config file.
     * @param string $directory Directory holding the config files
     * @param string|null $cacheFile Compiled config cache, or null to always read the sources
     * @param bool $authoritative When true the cache is trusted as-is (production); the
     *        config files and .env are not hashed on every request. Clear the cache file
     *        after a deploy to rebuild it.
     */
    public static function fromDirectory(string $directory, ?string $cacheFile = null, bool $authoritative = false): self
    {
        if ($cacheFile !== null) {
            $cached = self::readCache($cacheFile, $directory, $authoritative);

            if ($cached !== null) {
                return new self($cached);
            }
        }

        $items = [];

        foreach (glob($directory . '/*.php') ?: [] as $file) {
            $items[basename($file, '.php')] = require $file;
        }

        if ($cacheFile !== null) {
            self::writeCache($cacheFile, $directory, $items);
        }

        return new self($items);
    }

    /**
     * Read the compiled config.
     *
     * War-time (authoritative) deployments skip hashing the config files, but still
     * invalidate when .env changes so a fresh environment is never paired with a
     * stale compiled config. Clear the cache file after editing config/*.php.
     * @param string $cacheFile Compiled config cache
     * @param string $directory Directory holding the config files
     * @param bool $authoritative Whether the config-file signature check is skipped
     * @return array|null Config items, or null when the cache is missing or stale
     */
    private static function readCache(string $cacheFile, string $directory, bool $authoritative): ?array
    {
        if (!is_file($cacheFile)) {
            return null;
        }

        $cached = require $cacheFile;

        if (!is_array($cached) || !isset($cached['items'])) {
            return null;
        }

        if ($authoritative) {
            return ($cached['env'] ?? null) === self::envSignature($directory) ? $cached['items'] : null;
        }

        return ($cached['signature'] ?? null) === self::signature($directory) ? $cached['items'] : null;
    }

    /**
     * Persist the consolidated config together with the signatures that produced it.
     * @param string $cacheFile Compiled config cache
     * @param string $directory Directory holding the config files
     * @param array $items Config items
     */
    private static function writeCache(string $cacheFile, string $directory, array $items): void
    {
        $parent = dirname($cacheFile);

        if (!is_dir($parent)) {
            mkdir($parent, 0777, true);
        }

        file_put_contents(
            $cacheFile,
            '<?php return ' . var_export([
                'signature' => self::signature($directory),
                'env' => self::envSignature($directory),
                'items' => $items,
            ], true) . ';',
            LOCK_EX
        );
    }

    /**
     * Fingerprint every config source (files plus .env) so any change invalidates the cache.
     * @param string $directory Directory holding the config files
     */
    private static function signature(string $directory): string
    {
        $entries = [];

        foreach (glob($directory . '/*.php') ?: [] as $file) {
            $entries[] = basename($file) . ':' . @filemtime($file);
        }

        $entries[] = 'env:' . self::envSignature($directory);

        return md5(implode('|', $entries));
    }

    /**
     * Fingerprint the .env file alone.
     * @param string $directory Directory holding the config files
     */
    private static function envSignature(string $directory): string
    {
        $envFile = dirname($directory) . '/.env';

        return is_file($envFile) ? (string) @filemtime($envFile) : '';
    }

    /**
     * Read a value using dot notation, e.g. get('app.debug').
     * @param string $key Config key
     * @param mixed $default Value returned when the key is missing
     */
    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->items;

        foreach (explode('.', $key) as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }
}
