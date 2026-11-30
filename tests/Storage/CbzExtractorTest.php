<?php
namespace Tests\Storage;

use Core\Storage\CbzExtractor;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use ZipArchive;

final class CbzExtractorTest extends TestCase
{
    private string $directory;

    /** @var list<string> Temporary files created by the test, removed on tearDown */
    private array $sources = [];

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-chapters-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        if (is_dir($this->directory)) {
            foreach ((array) glob($this->directory . '/*/*') as $file) {
                @unlink($file);
            }

            foreach ((array) glob($this->directory . '/*') as $dir) {
                @rmdir($dir);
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

    public function testExtractsOnlyNumberedImagesOrderedByNumber(): void
    {
        $archive = $this->archive([
            'capa.jpg' => 'cover',
            'ComicInfo.xml' => '<xml/>',
            'pages/001.jpg' => 'first',
            'page_02.png' => 'second',
            '10.webp' => 'third',
            'README.txt' => 'notes',
        ]);

        $pages = $this->extractor()->extract($archive, '7');

        $this->assertSame(
            [
                '/uploads/chapters/7/0001.jpg',
                '/uploads/chapters/7/0002.png',
                '/uploads/chapters/7/0003.webp',
            ],
            $pages
        );
        $this->assertSame('first', file_get_contents($this->directory . '/7/0001.jpg'));
        $this->assertSame('second', file_get_contents($this->directory . '/7/0002.png'));
        $this->assertSame('third', file_get_contents($this->directory . '/7/0003.webp'));
        $this->assertFileDoesNotExist($this->directory . '/7/capa.jpg');
    }

    public function testIgnoresImageWithoutANumberInItsName(): void
    {
        $archive = $this->archive(['capa.jpg' => 'cover', 'thumbnail.png' => 'thumb']);

        $this->expectException(RuntimeException::class);

        $this->extractor()->extract($archive, '7');
    }

    public function testLeavesNothingBehindWhenNoNumberedImageIsFound(): void
    {
        $archive = $this->archive(['capa.jpg' => 'cover']);

        try {
            $this->extractor()->extract($archive, '7');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertDirectoryDoesNotExist($this->directory . '/7');
    }

    public function testThrowsWhenTheArchiveCannotBeRead(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-src-' . bin2hex(random_bytes(8)) . '.cbz';
        file_put_contents($path, 'not a zip');
        $this->sources[] = $path;

        $this->expectException(RuntimeException::class);

        $this->extractor()->extract($path, '7');
    }

    public function testDeleteRemovesTheExtractedPages(): void
    {
        $archive = $this->archive(['001.jpg' => 'page']);
        $extractor = $this->extractor();

        $extractor->extract($archive, '7');
        $this->assertFileExists($this->directory . '/7/0001.jpg');

        $extractor->delete('7');

        $this->assertDirectoryDoesNotExist($this->directory . '/7');
    }

    public function testDeleteIgnoresAMissingFolder(): void
    {
        $this->extractor()->delete('missing');

        $this->assertDirectoryDoesNotExist($this->directory);
    }

    public function testListsTheStoredPagesInReadingOrder(): void
    {
        $archive = $this->archive(['001.jpg' => 'first', 'page_02.png' => 'second']);
        $extractor = $this->extractor();

        $extractor->extract($archive, '7');

        $this->assertSame(
            ['/uploads/chapters/7/0001.jpg', '/uploads/chapters/7/0002.png'],
            $extractor->pages('7')
        );
    }

    public function testListsNoPageForAMissingFolder(): void
    {
        $this->assertSame([], $this->extractor()->pages('missing'));
    }

    private function extractor(): CbzExtractor
    {
        return new CbzExtractor($this->directory, '/uploads/chapters');
    }

    /**
     * Build a .cbz (ZIP) file holding the given entries, keyed by entry name.
     * @param array<string, string> $entries Entry contents indexed by entry name
     */
    private function archive(array $entries): string
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-cbz-' . bin2hex(random_bytes(8)) . '.cbz';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $this->sources[] = $path;

        return $path;
    }
}
