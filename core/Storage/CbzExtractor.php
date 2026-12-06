<?php
namespace Core\Storage;

use RuntimeException;
use ZipArchive;

/**
 * Extracts the numbered images of a .cbz (ZIP) comic archive into a directory.
 *
 * A CBZ is a ZIP that holds the pages as images; it usually also carries files that are not pages
 * (covers, ComicInfo.xml, thumbnails). Only images whose file name contains a number are kept, and
 * they are ordered by that number, so "001.jpg" becomes the first page and "page_02.png" the second.
 * Everything else is ignored. Pages are renamed to a zero padded sequence so the reading order does
 * not depend on the names inside the archive.
 */
final class CbzExtractor
{
    /** Image extensions accepted as comic pages. */
    private const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'bmp', 'avif'];

    /** Number taken from the page file name to order the pages. */
    private const NUMBER_PATTERN = '/(\d+)/';

    /** Largest decompressed size accepted for a single page, guarding against zip bombs. */
    private const MAX_PAGE_BYTES = 20 * 1024 * 1024;

    /**
     * @param string $directory Absolute directory the pages are extracted to
     * @param string $publicPrefix URL prefix prepended to each stored page
     */
    public function __construct(private string $directory, private string $publicPrefix = '') {}

    /**
     * Build the page extractor from config/upload.php.
     */
    public static function fromConfig(): self
    {
        $config = require dirname(__DIR__, 2) . '/config/upload.php';

        return new self($config['chapters_directory'], $config['chapters_url']);
    }

    /**
     * Extract the numbered pages of an archive into $directory/$folder.
     * @param string $archive Absolute path of the .cbz file
     * @param string $folder Sub directory the pages are stored in, usually the chapter id
     * @return list<string> Public paths of the stored pages, ordered by their number
     * @throws RuntimeException When the archive cannot be read or holds no numbered image
     */
    public function extract(string $archive, string $folder): array
    {
        $zip = new ZipArchive();

        if ($zip->open($archive) !== true) {
            throw new RuntimeException('The archive could not be read.');
        }

        try {
            $entries = $this->orderedPages($zip);

            if ($entries === []) {
                throw new RuntimeException('The archive does not contain any numbered image.');
            }

            return $this->write($entries, $zip, $folder);
        } catch (RuntimeException $exception) {
            $this->delete($folder);

            throw $exception;
        } finally {
            $zip->close();
        }
    }

    /**
     * List the public paths of the pages already stored in a folder, ordered by file name.
     * The stored names are a zero padded sequence, so the name order is the reading order.
     * @param string $folder Sub directory the pages were extracted to, usually the chapter id
     * @return list<string> Public paths of the stored pages, empty when the folder is missing
     */
    public function pages(string $folder): array
    {
        $target = $this->path($folder);
        $files = is_dir($target) ? glob($target . '/*') ?: [] : [];

        sort($files);

        $prefix = rtrim($this->publicPrefix, '/') . '/' . trim(str_replace('\\', '/', $folder), '/');

        return array_map(static fn (string $file): string => $prefix . '/' . basename($file), $files);
    }

    /**
     * Remove a previously extracted folder with its pages, ignoring a missing folder.
     * @param string $folder Folder passed to extract()
     */
    public function delete(string $folder): void
    {
        $target = $this->path($folder);

        if (!is_dir($target)) {
            return;
        }

        foreach (glob($target . '/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($target);
    }

    /**
     * Write the ordered pages into the target folder and return their public paths.
     * @param list<string> $entries Ordered archive entry names
     * @param string $folder Sub directory the pages are stored in
     * @return list<string> Public paths of the stored pages
     */
    private function write(array $entries, ZipArchive $zip, string $folder): array
    {
        $target = $this->path($folder);
        $this->ensureDirectory($target);

        $prefix = rtrim($this->publicPrefix, '/') . '/' . trim(str_replace('\\', '/', $folder), '/');
        $stored = [];

        foreach ($entries as $index => $entry) {
            $stat = $zip->statName($entry);

            if (is_array($stat) && ($stat['size'] ?? 0) > self::MAX_PAGE_BYTES) {
                throw new RuntimeException('A page of the archive is too large.');
            }

            $name = sprintf('%04d.%s', $index + 1, $this->extension($entry));
            $contents = $zip->getFromName($entry);

            if ($contents === false) {
                throw new RuntimeException('A page of the archive could not be read.');
            }

            if (file_put_contents($target . '/' . $name, $contents) === false) {
                throw new RuntimeException('A page could not be stored.');
            }

            $stored[] = $prefix . '/' . $name;
        }

        return $stored;
    }

    /**
     * List the archive entries that are numbered images, ordered by the number in their name.
     * @return list<string> Entry names
     */
    private function orderedPages(ZipArchive $zip): array
    {
        $pages = [];

        for ($index = 0; $index < $zip->numFiles; $index++) {
            $entry = $zip->getNameIndex($index);

            if ($entry === false || str_ends_with($entry, '/') || !$this->isImage($entry)) {
                continue;
            }

            $number = $this->number($entry);

            if ($number !== null) {
                $pages[] = ['number' => $number, 'entry' => $entry];
            }
        }

        usort($pages, static fn (array $left, array $right): int => $left['number'] <=> $right['number']);

        return array_column($pages, 'entry');
    }

    /**
     * Number found in the page file name, or null when the name carries no digit.
     * @param string $entry Archive entry name
     */
    private function number(string $entry): ?int
    {
        return preg_match(self::NUMBER_PATTERN, basename(str_replace('\\', '/', $entry)), $matches) === 1
            ? (int) $matches[1]
            : null;
    }

    /**
     * Whether the entry name carries an image extension.
     * @param string $entry Archive entry name
     */
    private function isImage(string $entry): bool
    {
        return in_array($this->extension($entry), self::EXTENSIONS, true);
    }

    /**
     * Lowercased extension of an archive entry.
     * @param string $entry Archive entry name
     */
    private function extension(string $entry): string
    {
        return strtolower(pathinfo(str_replace('\\', '/', $entry), PATHINFO_EXTENSION));
    }

    /**
     * @param string $folder Sub directory the pages are stored in
     */
    private function path(string $folder): string
    {
        return rtrim(str_replace('\\', '/', $this->directory), '/') . '/' . trim(str_replace('\\', '/', $folder), '/');
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }
    }
}
