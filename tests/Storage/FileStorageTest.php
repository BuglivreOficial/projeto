<?php
namespace Tests\Storage;

use Core\Http\UploadedFile;
use Core\Storage\FileStorage;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FileStorageTest extends TestCase
{
    /** 1x1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $directory;

    /** @var list<string> Source files created by the test, removed on tearDown */
    private array $sources = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-storage-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            foreach (glob($this->directory . '/*') ?: [] as $file) {
                @unlink($file);
            }

            @rmdir($this->directory);
        }

        foreach ($this->sources as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->sources = [];
    }

    public function testSupportsKnownImageTypes(): void
    {
        $storage = $this->storage();

        $this->assertTrue($storage->supports('image/jpeg'));
        $this->assertTrue($storage->supports('image/png'));
        $this->assertTrue($storage->supports('image/webp'));
        $this->assertTrue($storage->supports('image/gif'));
    }

    public function testDoesNotSupportOtherTypes(): void
    {
        $storage = $this->storage();

        $this->assertFalse($storage->supports('application/pdf'));
        $this->assertFalse($storage->supports('text/plain'));
        $this->assertFalse($storage->supports(''));
    }

    public function testStoreMovesTheFileIntoTheDirectory(): void
    {
        $stored = $this->storage()->store($this->png());

        $this->assertStringStartsWith('/uploads/covers/', $stored);
        $this->assertStringEndsWith('.png', $stored);
        $this->assertFileExists($this->directory . DIRECTORY_SEPARATOR . basename($stored));
    }

    public function testStoreGeneratesARandomNameIgnoringTheClientName(): void
    {
        $stored = $this->storage()->store($this->png('../../evil.php'));

        $this->assertStringStartsWith('/uploads/covers/', $stored);
        $this->assertStringEndsWith('.png', $stored);
        $this->assertStringNotContainsString('evil', $stored);
    }

    public function testStoreRejectsUnsupportedFileTypes(): void
    {
        $this->expectException(RuntimeException::class);

        $this->storage()->store($this->text());
    }

    public function testDeleteRemovesAStoredFile(): void
    {
        $storage = $this->storage();
        $stored = $storage->store($this->png());

        $storage->delete($stored);

        $this->assertFileDoesNotExist($this->directory . DIRECTORY_SEPARATOR . basename($stored));
    }

    public function testDeleteIgnoresAMissingFile(): void
    {
        $storage = $this->storage();

        $storage->delete('/uploads/covers/missing.png');

        $this->assertDirectoryDoesNotExist($this->directory);
    }

    private function storage(): FileStorage
    {
        return new FileStorage($this->directory, '/uploads/covers');
    }

    private function png(string $name = 'cover.png'): UploadedFile
    {
        $path = $this->source(base64_decode(self::PNG, true), 'png');

        return new UploadedFile($name, $path, filesize($path) ?: 0, UPLOAD_ERR_OK);
    }

    private function text(): UploadedFile
    {
        $path = $this->source('plain text', 'txt');

        return new UploadedFile('notes.txt', $path, filesize($path) ?: 0, UPLOAD_ERR_OK);
    }

    private function source(string $contents, string $extension): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-src-' . bin2hex(random_bytes(8)) . '.' . $extension;
        file_put_contents($path, $contents);
        $this->sources[] = $path;

        return $path;
    }
}
