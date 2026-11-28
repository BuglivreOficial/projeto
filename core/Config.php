<?php
namespace Core;

final class Config
{
    private function __construct(private array $items) {}

    /**
     * Load every PHP file of the directory, keyed by its file name.
     * @param string $directory Directory holding the config files
     */
    public static function fromDirectory(string $directory): self
    {
        $items = [];

        foreach (glob($directory . '/*.php') ?: [] as $file) {
            $items[basename($file, '.php')] = require $file;
        }

        return new self($items);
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
