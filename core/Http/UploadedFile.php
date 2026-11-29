<?php
namespace Core\Http;

/**
 * A single uploaded file, extracted from the $_FILES superglobal.
 */
final class UploadedFile
{
    /**
     * @param string $name Original client file name
     * @param string $tmpPath Temporary path PHP stored the upload at
     * @param int $size Size in bytes
     * @param int $error UPLOAD_ERR_* status code
     */
    public function __construct(
        public readonly string $name,
        public readonly string $tmpPath,
        public readonly int $size,
        public readonly int $error
    ) {}

    /**
     * Build an uploaded file from a single $_FILES entry.
     * @param array $file Entry with name, tmp_name, size and error keys
     */
    public static function fromArray(array $file): self
    {
        return new self(
            (string) ($file['name'] ?? ''),
            (string) ($file['tmp_name'] ?? ''),
            (int) ($file['size'] ?? 0),
            (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE)
        );
    }

    /**
     * Whether PHP reported a successful upload.
     */
    public function isValid(): bool
    {
        return $this->error === UPLOAD_ERR_OK;
    }

    /**
     * Whether the request carried a file for this field at all.
     */
    public function wasProvided(): bool
    {
        return $this->error !== UPLOAD_ERR_NO_FILE;
    }

    /**
     * MIME type detected from the file content, never from the client supplied payload.
     */
    public function mimeType(): string
    {
        $type = @mime_content_type($this->tmpPath);

        return is_string($type) ? $type : '';
    }

    /**
     * Move the uploaded file to its final destination.
     * @param string $destination Absolute destination path
     */
    public function moveTo(string $destination): bool
    {
        if (is_uploaded_file($this->tmpPath)) {
            return move_uploaded_file($this->tmpPath, $destination);
        }

        return rename($this->tmpPath, $destination);
    }
}
