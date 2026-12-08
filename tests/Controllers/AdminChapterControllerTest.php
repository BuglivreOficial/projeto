<?php
namespace Tests\Controllers;

use App\Controllers\Admin\AdminChapterController;
use App\Models\Manga;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use App\Repositories\NotificationRepository;
use App\Requests\CreateChapterRequest;
use App\Requests\UpdateChapterRequest;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Exceptions\ValidationException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\UploadedFile;
use Core\Security\AuthenticatedUser;
use Core\Storage\CbzExtractor;
use PDO;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class AdminChapterControllerTest extends TestCase
{
    private string $directory;

    /** @var list<string> Temporary archives created by the test, removed on tearDown */
    private array $sources = [];

    private PDO $pdo;
    private ChapterRepository $chapters;
    private AdminChapterController $controller;

    protected function setUp(): void
    {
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
        $this->pdo->exec(
            'CREATE TABLE manga_categories (
                manga_id INTEGER NOT NULL,
                category_id INTEGER NOT NULL,
                PRIMARY KEY (manga_id, category_id)
            )'
        );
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
                title TEXT NULL,
                pages_count INTEGER NOT NULL DEFAULT 0,
                UNIQUE (manga_id, number)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE favorites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (user_id, manga_id)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE notifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                chapter_id INTEGER NULL,
                type TEXT NOT NULL DEFAULT \'chapter_published\',
                read_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )'
        );

        $mangas = new MangaRepository($this->pdo);
        $mangas->create('One Piece', '/uploads/covers/one-piece.png', 'A great adventure.', Manga::STATUS_IN_PROGRESS, 1, []);

        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-chapter-pages-' . bin2hex(random_bytes(8));
        $this->chapters = new ChapterRepository($this->pdo);
        $this->controller = new AdminChapterController(
            $this->chapters,
            $mangas,
            new CbzExtractor($this->directory, '/uploads/chapters'),
            new NotificationRepository($this->pdo)
        );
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

    public function testStorePublishesAChapterCountingTheNumberedPages(): void
    {
        $response = $this->controller->store(
            $this->request($this->archive(['001.jpg' => 'a', 'page_2.png' => 'b', 'capa.jpg' => 'c'])),
            $this->moderator(),
            $this->createRequest(),
            '1'
        );

        $this->assertSame(201, $response->status());
        $this->assertSame(1, $response->data()['manga_id']);
        $this->assertSame('1', $response->data()['number']);
        $this->assertSame('The beginning', $response->data()['title']);
        $this->assertSame(2, $response->data()['pages_count']);
        $this->assertFileExists($this->directory . '/1/0001.jpg');
        $this->assertFileExists($this->directory . '/1/0002.png');
    }

    public function testStoreNotifiesTheUsersWhoFavoritedTheManga(): void
    {
        $this->pdo->exec('INSERT INTO favorites (user_id, manga_id) VALUES (1, 1), (2, 1), (3, 2)');

        $response = $this->controller->store(
            $this->request($this->archive(['001.jpg' => 'a'])),
            $this->moderator(),
            $this->createRequest(),
            '1'
        );

        $this->assertSame(201, $response->status());
        $this->assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM notifications WHERE manga_id = 1')->fetchColumn());
    }

    public function testStoreRejectsADuplicatedNumber(): void
    {
        $this->controller->store($this->request($this->archive(['001.jpg' => 'a'])), $this->moderator(), $this->createRequest(), '1');

        $this->expectException(ConflictException::class);

        $this->controller->store($this->request($this->archive(['001.jpg' => 'a'])), $this->moderator(), $this->createRequest(), '1');
    }

    public function testStoreRejectsAnUnknownManga(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->store($this->request($this->archive(['001.jpg' => 'a'])), $this->moderator(), $this->createRequest(), '999');
    }

    public function testStoreRequiresAnArchive(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->store($this->request(null), $this->moderator(), $this->createRequest(), '1');
    }

    public function testStoreRejectsAnArchiveWithoutNumberedPages(): void
    {
        $this->expectException(ValidationException::class);

        try {
            $this->controller->store($this->request($this->archive(['capa.jpg' => 'c'])), $this->moderator(), $this->createRequest(), '1');
        } finally {
            $this->assertSame([], $this->chapters->allByManga(1));
        }
    }

    public function testIndexListsTheChaptersOfAManga(): void
    {
        $this->controller->store($this->request($this->archive(['001.jpg' => 'a'])), $this->moderator(), $this->createRequest(), '1');
        $this->controller->store($this->request($this->archive(['001.jpg' => 'a'])), $this->moderator(), $this->createRequest('2'), '1');

        $response = $this->controller->index($this->moderator(), '1');

        $this->assertSame(200, $response->status());
        $this->assertCount(2, $response->data());
        $this->assertSame(['1', '2'], array_map(static fn (array $chapter): string => $chapter['number'], $response->data()));
    }

    public function testIndexThrowsWhenMangaDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->index($this->moderator(), '999');
    }

    public function testUpdateChangesTheNumberAndTitle(): void
    {
        $created = $this->store();

        $request = new UpdateChapterRequest();
        $request->number = '1.5';
        $request->title = 'Remastered';

        $response = $this->controller->update($this->moderator(), $request, (string) $created->data()['id']);

        $this->assertSame('1.5', $response->data()['number']);
        $this->assertSame('Remastered', $response->data()['title']);
    }

    public function testUpdateWithoutFieldsKeepsTheCurrentValues(): void
    {
        $created = $this->store();

        $response = $this->controller->update($this->moderator(), new UpdateChapterRequest(), (string) $created->data()['id']);

        $this->assertSame('1', $response->data()['number']);
        $this->assertSame('The beginning', $response->data()['title']);
        $this->assertSame(2, $response->data()['pages_count']);
    }

    public function testUpdateRejectsANumberUsedByAnotherChapter(): void
    {
        $this->store();
        $second = $this->controller->store(
            $this->request($this->archive(['001.jpg' => 'a'])),
            $this->moderator(),
            $this->createRequest('2'),
            '1'
        );

        $request = new UpdateChapterRequest();
        $request->number = '1';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->moderator(), $request, (string) $second->data()['id']);
    }

    public function testUpdateThrowsWhenChapterDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->update($this->moderator(), new UpdateChapterRequest(), '999');
    }

    public function testDestroyRemovesTheChapterAndItsPages(): void
    {
        $created = $this->store();

        $response = $this->controller->destroy($this->admin(), (string) $created->data()['id']);

        $this->assertSame(200, $response->status());
        $this->assertNull($this->chapters->findById((int) $created->data()['id']));
        $this->assertDirectoryDoesNotExist($this->directory . '/1');
    }

    public function testDestroyThrowsWhenChapterDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->destroy($this->admin(), '999');
    }

    private function store(): Response
    {
        return $this->controller->store(
            $this->request($this->archive(['001.jpg' => 'a', '002.jpg' => 'b'])),
            $this->moderator(),
            $this->createRequest(),
            '1'
        );
    }

    private function createRequest(string $number = '1'): CreateChapterRequest
    {
        $request = new CreateChapterRequest();
        $request->number = $number;
        $request->title = 'The beginning';

        return $request;
    }

    private function request(?UploadedFile $archive): Request
    {
        return new Request('POST', '/admin/mangas/1/chapters', '127.0.0.1', [], [], $archive === null ? [] : ['archive' => $archive]);
    }

    /**
     * Build an uploaded .cbz (ZIP) file holding the given entries, keyed by entry name.
     * @param array<string, string> $entries Entry contents indexed by entry name
     */
    private function archive(array $entries): UploadedFile
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-cbz-' . bin2hex(random_bytes(8)) . '.cbz';

        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        foreach ($entries as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();
        $this->sources[] = $path;

        return new UploadedFile('chapter.cbz', $path, filesize($path) ?: 0, UPLOAD_ERR_OK);
    }

    private function moderator(int $id = 9): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'mod@example.com', 'moderador');
    }

    private function admin(int $id = 8): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'admin@example.com', 'admin');
    }
}
