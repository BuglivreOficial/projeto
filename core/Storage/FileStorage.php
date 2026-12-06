<?php
namespace Core\Storage;

use Core\Http\UploadedFile;
use RuntimeException;

/**
 * Stores uploaded files under a local directory and exposes their public path.
 */
final class FileStorage
{
    /** Extension written to disk for every supported MIME type; the client file name is never trusted. */
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /**
     * @param string $directory Absolute directory the files are stored in
     * @param string $publicPrefix URL prefix prepended to the stored file name
     */
    public function __construct(private string $directory, private string $publicPrefix = '') {}

    /**
     * Build the cover storage from config/upload.php.
     */
    public static function fromConfig(): self
    {
        $config = require dirname(__DIR__, 2) . '/config/upload.php';

        return new self($config['covers_directory'], $config['covers_url']);
    }

    /**
     * Whether the storage can persist the given MIME type.
     * @param string $mimeType MIME type detected from the file content
     */
    public function supports(string $mimeType): bool
    {
        return isset(self::EXTENSIONS[$mimeType]);
    }

    /**
     * Move an uploaded file into the storage and return its public path.
     * @param UploadedFile $file Uploaded file to persist
     */
    public function store(UploadedFile $file): string
    {
        $extension = self::EXTENSIONS[$file->mimeType()] ?? null;

        if ($extension === null) {
            throw new RuntimeException('Unsupported file type.');
        }

        $this->ensureDirectory();

        $name = bin2hex(random_bytes(16)) . '.' . $extension;

        if (!$file->moveTo($this->path($name))) {
            throw new RuntimeException('Unable to store the uploaded file.');
        }

        return rtrim($this->publicPrefix, '/') . '/' . $name;
    }

    /**
     * Remove a previously stored file, ignoring a missing file.
     * @param string $publicPath Public path returned by store()
     */
    public function delete(string $publicPath): void
    {
        $path = $this->path(basename($publicPath));

        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * @param string $name Stored file name
     */
    private function path(string $name): string
    {
        return rtrim(str_replace('\\', '/', $this->directory), '/') . '/' . $name;
    }

    private function ensureDirectory(): void
    {
        if (!is_dir($this->directory)) {
            mkdir($this->directory, 0755, true);
        }
    }
}
