<?php
namespace Tests\Http;

use Core\Http\UploadedFile;
use PHPUnit\Framework\TestCase;

final class UploadedFileTest extends TestCase
{
    /** 1x1 transparent PNG, enough for mime_content_type() to recognize the content. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    /** @var list<string> Temporary files created by the test, removed on tearDown */
    private array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->temporaryFiles = [];
    }

    public function testFromArrayMapsTheSuperglobalEntry(): void
    {
        $file = UploadedFile::fromArray([
            'name' => 'cover.png',
            'tmp_name' => 'C:/tmp/php123.tmp',
            'size' => 2048,
            'error' => UPLOAD_ERR_OK,
        ]);

        $this->assertSame('cover.png', $file->name);
        $this->assertSame('C:/tmp/php123.tmp', $file->tmpPath);
        $this->assertSame(2048, $file->size);
        $this->assertSame(UPLOAD_ERR_OK, $file->error);
    }

    public function testFromArrayDefaultsToNoFile(): void
    {
        $file = UploadedFile::fromArray([]);

        $this->assertSame('', $file->name);
        $this->assertSame('', $file->tmpPath);
        $this->assertSame(0, $file->size);
        $this->assertSame(UPLOAD_ERR_NO_FILE, $file->error);
    }

    public function testIsValidOnlyForSuccessfulUploads(): void
    {
        $this->assertTrue($this->file(UPLOAD_ERR_OK)->isValid());
        $this->assertFalse($this->file(UPLOAD_ERR_NO_FILE)->isValid());
        $this->assertFalse($this->file(UPLOAD_ERR_INI_SIZE)->isValid());
    }

    public function testWasProvidedIsFalseOnlyWhenNoFileWasSent(): void
    {
        $this->assertFalse($this->file(UPLOAD_ERR_NO_FILE)->wasProvided());
        $this->assertTrue($this->file(UPLOAD_ERR_OK)->wasProvided());
        $this->assertTrue($this->file(UPLOAD_ERR_INI_SIZE)->wasProvided());
    }

    public function testMimeTypeIsDetectedFromTheContent(): void
    {
        $file = new UploadedFile('cover.png', $this->png(), 0, UPLOAD_ERR_OK);

        $this->assertSame('image/png', $file->mimeType());
    }

    public function testMimeTypeIsEmptyWhenTheFileIsMissing(): void
    {
        $file = new UploadedFile('ghost.png', $this->tempPath('png'), 0, UPLOAD_ERR_OK);

        $this->assertSame('', $file->mimeType());
    }

    public function testMoveToRelocatesTheFile(): void
    {
        $source = $this->png();
        $destination = $this->tempPath('png');

        $file = new UploadedFile('cover.png', $source, 0, UPLOAD_ERR_OK);

        $this->assertTrue($file->moveTo($destination));
        $this->assertFileExists($destination);
        $this->assertFileDoesNotExist($source);

        @unlink($destination);
    }

    private function file(int $error): UploadedFile
    {
        return new UploadedFile('cover.png', 'C:/tmp/php123.tmp', 10, $error);
    }

    /**
     * Write the sample PNG to a temporary file and track it for cleanup.
     */
    private function png(): string
    {
        $path = $this->tempPath('png');
        file_put_contents($path, base64_decode(self::PNG, true));
        $this->temporaryFiles[] = $path;

        return $path;
    }

    private function tempPath(string $extension): string
    {
        return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-' . bin2hex(random_bytes(8)) . '.' . $extension;
    }
}
