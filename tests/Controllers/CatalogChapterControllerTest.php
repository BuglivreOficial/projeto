<?php
namespace Tests\Controllers;

use App\Controllers\Catalog\ChapterController;
use App\Models\Manga;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use Core\Exceptions\NotFoundException;
use Core\Storage\CbzExtractor;
use PDO;
use PHPUnit\Framework\TestCase;

final class CatalogChapterControllerTest extends TestCase
{
    private string $directory;
    private PDO $pdo;
    private MangaRepository $mangas;
    private ChapterRepository $chapters;
    private ChapterController $controller;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-pages-' . bin2hex(random_bytes(8));

        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        $this->pdo->exec(
            'CREATE TABLE mangas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                cover TEXT NOT NULL,
                synopsis TEXT NOT NULL,
                status TEXT NOT NULL,
                author_id INTEGER NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $this->pdo->exec('CREATE TABLE manga_categories (manga_id INTEGER NOT NULL, category_id INTEGER NOT NULL)');
        $this->pdo->exec(
            'CREATE TABLE manga_titles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                type TEXT NOT NULL DEFAULT \'synonym\',
                UNIQUE (manga_id, title)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE search_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                operation TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE chapters (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                number TEXT NOT NULL,
                title TEXT,
                pages_count INTEGER NOT NULL DEFAULT 0
            )'
        );

        $this->mangas = new MangaRepository($this->pdo);
        $this->chapters = new ChapterRepository($this->pdo);
        $this->controller = new ChapterController(
            $this->mangas,
            $this->chapters,
            new CbzExtractor($this->directory, '/uploads/chapters')
        );
    }

    protected function tearDown(): void
    {
        if (!is_dir($this->directory)) {
            return;
        }

        foreach ((array) glob($this->directory . '/*/*') as $file) {
            @unlink($file);
        }

        foreach ((array) glob($this->directory . '/*') as $dir) {
            @rmdir($dir);
        }

        @rmdir($this->directory);
    }

    public function testIndexListsTheChaptersOfAnActiveManga(): void
    {
        $manga = $this->create('One Piece');
        $this->chapter($manga->id, '1', 'Romance Dawn', ['0001.jpg']);

        $response = $this->controller->index('one-piece');

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data());
        $this->assertSame('1', $response->data()[0]['number']);
        $this->assertSame(1, $response->data()[0]['pages_count']);
    }

    public function testIndexThrowsWhenTheMangaIsInactive(): void
    {
        $manga = $this->create('One Piece');
        $this->mangas->deactivate($manga->id);

        $this->expectException(NotFoundException::class);

        $this->controller->index('one-piece');
    }

    public function testShowReturnsTheChapterWithItsPages(): void
    {
        $manga = $this->create('One Piece');
        $this->chapter($manga->id, '1', 'Romance Dawn', ['0001.jpg', '0002.png']);

        $response = $this->controller->show('one-piece', '1');

        $data = $response->data();

        $this->assertSame('Romance Dawn', $data['title']);
        $this->assertSame(2, $data['pages_count']);
        $this->assertSame(
            ['/uploads/chapters/1/0001.jpg', '/uploads/chapters/1/0002.png'],
            $data['pages']
        );
    }

    public function testShowThrowsWhenTheChapterDoesNotExist(): void
    {
        $this->create('One Piece');

        $this->expectException(NotFoundException::class);

        $this->controller->show('one-piece', '99');
    }

    private function create(string $name): Manga
    {
        return $this->mangas->create(
            $name,
            '/uploads/covers/' . Manga::slugify($name) . '.png',
            'Synopsis of ' . $name,
            Manga::STATUS_IN_PROGRESS,
            1,
            []
        );
    }

    /**
     * @param list<string> $pages Page file names to write under the chapter folder
     */
    private function chapter(int $mangaId, string $number, ?string $title, array $pages): void
    {
        $chapter = $this->chapters->create($mangaId, $number, $title);
        $folder = $this->directory . '/' . $chapter->id;

        if (!is_dir($folder)) {
            mkdir($folder, 0777, true);
        }

        foreach ($pages as $page) {
            file_put_contents($folder . '/' . $page, 'page');
        }

        $this->chapters->setPages($chapter->id, count($pages));
    }
}
