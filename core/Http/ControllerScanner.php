<?php
namespace Core\Http;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class ControllerScanner
{
    private const NAMESPACE_PREFIX = 'App\\Controllers\\';

    /**
     * @param string $directory Controllers root directory
     */
    public function __construct(private string $directory) {}

    /**
     * @return string[] Fully qualified controller class names
     */
    public function classes(): array
    {
        $classes = [];

        foreach ($this->files() as $relativePath) {
            $classes[] = self::NAMESPACE_PREFIX . str_replace(['/', '\\'], '\\', $relativePath);
        }

        return $classes;
    }

    /**
     * Fingerprint the controller files (path + mtime) so changes invalidate the cache.
     */
    public function signature(): string
    {
        $entries = [];

        foreach ($this->files() as $relativePath) {
            $entries[] = $relativePath . ':' . @filemtime($this->directory . '/' . $relativePath . '.php');
        }

        return md5(implode('|', $entries));
    }

    /**
     * @return string[] Paths relative to the scanned directory, without the .php extension
     */
    private function files(): array
    {
        $basePath = rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR;
        $files = [];

        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->directory, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST
        );

        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getExtension() === 'php') {
                $relativePath = substr($file->getPathname(), strlen($basePath));
                $files[] = substr($relativePath, 0, -strlen('.' . $file->getExtension()));
            }
        }

        return $files;
    }
}
