<?php
namespace Tests\Controllers;

use App\Controllers\Admin\AdminMangaController;
use App\Models\Manga;
use App\Models\MangaTitle;
use App\Repositories\AuthorRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use App\Requests\CreateMangaRequest;
use App\Requests\UpdateMangaRequest;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Exceptions\ValidationException;
use Core\Http\Request;
use Core\Http\Response;
use Core\Http\UploadedFile;
use Core\Security\AuthenticatedUser;
use Core\Storage\CbzExtractor;
use Core\Storage\FileStorage;
use PDO;
use PHPUnit\Framework\TestCase;

final class AdminMangaControllerTest extends TestCase
{
    /** 1x1 transparent PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAAC0lEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private string $directory;
    private string $pagesDirectory;

    /** @var list<string> Source files created by the test, removed on tearDown */
    private array $sources = [];

    private MangaRepository $mangas;
    private ChapterRepository $chapters;
    private AdminMangaController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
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
        $pdo->exec(
            'CREATE TABLE manga_categories (
                manga_id INTEGER NOT NULL,
                category_id INTEGER NOT NULL,
                PRIMARY KEY (manga_id, category_id)
            )'
        );
        $pdo->exec(
            'CREATE TABLE manga_titles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                type TEXT NOT NULL DEFAULT \'synonym\',
                UNIQUE (manga_id, title)
            )'
        );
        $pdo->exec(
            'CREATE TABLE search_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                operation TEXT NOT NULL
            )'
        );
        $pdo->exec(
            'CREATE TABLE authors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $pdo->exec(
            'CREATE TABLE categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $pdo->exec(
            'CREATE TABLE chapters (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                number TEXT NOT NULL,
                title TEXT NULL,
                pages_count INTEGER NOT NULL DEFAULT 0
            )'
        );

        $authors = new AuthorRepository($pdo);
        $authors->create('Eiichiro Oda');

        $categories = new CategoryRepository($pdo);
        $categories->create('Ação');
        $categories->create('Aventura');

        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-covers-' . bin2hex(random_bytes(8));
        $this->pagesDirectory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-pages-' . bin2hex(random_bytes(8));
        $this->mangas = new MangaRepository($pdo);
        $this->chapters = new ChapterRepository($pdo);
        $this->controller = new AdminMangaController(
            $this->mangas,
            $authors,
            $categories,
            new FileStorage($this->directory, '/uploads/covers'),
            $this->chapters,
            new CbzExtractor($this->pagesDirectory, '/uploads/chapters')
        );
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->directory);
        $this->removeDirectory($this->pagesDirectory);

        foreach ($this->sources as $file) {
            if (is_file($file)) {
                @unlink($file);
            }
        }

        $this->sources = [];
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (glob($directory . '/*') ?: [] as $entry) {
            is_dir($entry) ? $this->removeDirectory($entry) : @unlink($entry);
        }

        @rmdir($directory);
    }

    public function testIndexListsEveryManga(): void
    {
        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest());

        $response = $this->controller->index($this->request(), $this->moderator());

        $this->assertSame(200, $response->status());
        $items = $response->data()['items'];
        $this->assertCount(1, $items);
        $this->assertSame('one-piece', $items[0]['slug']);
    }

    public function testStoreCreatesMangaWithCover(): void
    {
        $response = $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest());

        $this->assertSame(201, $response->status());
        $this->assertSame('One Piece', $response->data()['name']);
        $this->assertSame('one-piece', $response->data()['slug']);
        $this->assertSame(Manga::STATUS_IN_PROGRESS, $response->data()['status']);
        $this->assertSame(1, $response->data()['author_id']);
        $this->assertSame([1], $response->data()['category_ids']);
        $this->assertTrue($response->data()['active']);
        $this->assertStringStartsWith('/uploads/covers/', $response->data()['cover']);
    }

    public function testStoreStoresAlternativeTitles(): void
    {
        $request = $this->createRequest(titles: [
            ['title' => 'Attack on Titan', 'type' => 'english'],
            ['title' => 'AoT', 'type' => 'abbreviation'],
        ]);

        $response = $this->controller->store($this->coverRequest(), $this->moderator(), $request);

        $this->assertSame(201, $response->status());
        $this->assertCount(2, $response->data()['titles']);
        $this->assertSame('Attack on Titan', $response->data()['titles'][0]['title']);
        $this->assertSame('abbreviation', $response->data()['titles'][1]['type']);
    }

    public function testStoreAcceptsPlainStringTitlesAsSynonyms(): void
    {
        $response = $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest(titles: ['One Piece']));

        $this->assertCount(1, $response->data()['titles']);
        $this->assertSame('synonym', $response->data()['titles'][0]['type']);
    }

    public function testStoreRejectsAnInvalidTitleType(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->store(
            $this->coverRequest(),
            $this->moderator(),
            $this->createRequest(titles: [['title' => 'OP', 'type' => 'unknown']])
        );
    }

    public function testStoreRejectsAnEmptyTitle(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest(titles: [['title' => '  ']]));
    }

    public function testUpdateReplacesTitles(): void
    {
        $created = $this->storeOnePiece();

        $request = new UpdateMangaRequest();
        $request->titles = [['title' => 'Wan Pisu', 'type' => 'romaji']];

        $response = $this->controller->update($this->requestWithCover(), $this->moderator(), $request, (string) $created->data()['id']);

        $this->assertCount(1, $response->data()['titles']);
        $this->assertSame('Wan Pisu', $response->data()['titles'][0]['title']);
        $this->assertSame(MangaTitle::TYPE_ROMAJI, $response->data()['titles'][0]['type']);
    }

    public function testStoreRejectsDuplicatedName(): void
    {
        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest());

        $this->expectException(ConflictException::class);

        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest());
    }

    public function testStoreRejectsNameDifferingOnlyByCase(): void
    {
        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest());

        $this->expectException(ConflictException::class);

        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest('ONE PIECE'));
    }

    public function testStoreRejectsUnknownAuthor(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest(authorId: '999'));
    }

    public function testStoreRejectsUnknownCategory(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest(categories: [999]));
    }

    public function testStoreRequiresCover(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->store($this->requestWithCover(), $this->moderator(), $this->createRequest());
    }

    public function testStoreRejectsUnsupportedCoverType(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->store($this->coverRequest($this->text()), $this->moderator(), $this->createRequest());
    }

    public function testUpdateChangesFieldsAndRegeneratesSlug(): void
    {
        $created = $this->storeOnePiece();

        $request = new UpdateMangaRequest();
        $request->name = 'One Piece Red';
        $request->status = Manga::STATUS_COMPLETED;
        $request->categories = [2];

        $response = $this->controller->update($this->requestWithCover(), $this->moderator(), $request, (string) $created->data()['id']);

        $this->assertSame('One Piece Red', $response->data()['name']);
        $this->assertSame('one-piece-red', $response->data()['slug']);
        $this->assertSame(Manga::STATUS_COMPLETED, $response->data()['status']);
        $this->assertSame([2], $response->data()['category_ids']);
    }

    public function testUpdateWithoutFieldsKeepsCurrentValues(): void
    {
        $created = $this->storeOnePiece();

        $response = $this->controller->update($this->requestWithCover(), $this->moderator(), new UpdateMangaRequest(), (string) $created->data()['id']);

        $this->assertSame('One Piece', $response->data()['name']);
        $this->assertSame('one-piece', $response->data()['slug']);
        $this->assertSame($created->data()['cover'], $response->data()['cover']);
        $this->assertSame([1], $response->data()['category_ids']);
    }

    public function testUpdateReplacesCoverWhenAFileIsSent(): void
    {
        $created = $this->storeOnePiece();
        $oldAbsolute = $this->directory . DIRECTORY_SEPARATOR . basename($created->data()['cover']);

        $response = $this->controller->update($this->coverRequest(), $this->moderator(), new UpdateMangaRequest(), (string) $created->data()['id']);

        $this->assertNotSame($created->data()['cover'], $response->data()['cover']);
        $this->assertFileDoesNotExist($oldAbsolute);
        $this->assertFileExists($this->directory . DIRECTORY_SEPARATOR . basename($response->data()['cover']));
    }

    public function testUpdateRejectsNameUsedByAnotherManga(): void
    {
        $this->storeOnePiece();
        $second = $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest('Naruto'));

        $request = new UpdateMangaRequest();
        $request->name = 'One Piece';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->requestWithCover(), $this->moderator(), $request, (string) $second->data()['id']);
    }

    public function testUpdateThrowsWhenMangaDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->update($this->requestWithCover(), $this->moderator(), new UpdateMangaRequest(), '999');
    }

    public function testDeactivateMarksMangaAsInactive(): void
    {
        $created = $this->storeOnePiece();

        $response = $this->controller->deactivate($this->moderator(), (string) $created->data()['id']);

        $this->assertFalse($response->data()['active']);
        $this->assertFalse($this->mangas->findById((int) $created->data()['id'])->isActive());
    }

    public function testActivateMarksMangaAsActive(): void
    {
        $created = $this->storeOnePiece();
        $this->controller->deactivate($this->moderator(), (string) $created->data()['id']);

        $response = $this->controller->activate($this->moderator(), (string) $created->data()['id']);

        $this->assertTrue($response->data()['active']);
    }

    public function testActivateThrowsWhenMangaDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->activate($this->moderator(), '999');
    }

    public function testDestroyRemovesTheManga(): void
    {
        $created = $this->storeOnePiece();

        $response = $this->controller->destroy($this->admin(), (string) $created->data()['id']);

        $this->assertSame(200, $response->status());
        $this->assertNull($this->mangas->findById((int) $created->data()['id']));
    }

    public function testDestroyThrowsWhenMangaDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->destroy($this->admin(), '999');
    }

    public function testDestroyRemovesTheChapterPagesFromDisk(): void
    {
        $created = $this->storeOnePiece();
        $mangaId = (int) $created->data()['id'];
        $chapter = $this->chapters->create($mangaId, '1', null);

        $folder = $this->pagesDirectory . DIRECTORY_SEPARATOR . $chapter->id;
        mkdir($folder, 0777, true);
        file_put_contents($folder . DIRECTORY_SEPARATOR . '0001.jpg', 'page');

        $this->controller->destroy($this->admin(), (string) $mangaId);

        $this->assertDirectoryDoesNotExist($folder);
    }

    private function storeOnePiece(): Response
    {
        return $this->controller->store($this->coverRequest(), $this->moderator(), $this->createRequest());
    }

    /**
     * @param list<int> $categories
     * @param list<mixed> $titles
     */
    private function createRequest(
        string $name = 'One Piece',
        array $categories = [1],
        string $authorId = '1',
        array $titles = []
    ): CreateMangaRequest {
        $request = new CreateMangaRequest();
        $request->name = $name;
        $request->synopsis = 'A great adventure.';
        $request->status = Manga::STATUS_IN_PROGRESS;
        $request->author_id = $authorId;
        $request->categories = $categories;
        $request->titles = $titles;

        return $request;
    }

    private function coverRequest(?UploadedFile $cover = null): Request
    {
        return $this->requestWithCover($cover ?? $this->png());
    }

    private function requestWithCover(?UploadedFile $cover = null): Request
    {
        return new Request('POST', '/admin/mangas', '127.0.0.1', [], [], $cover === null ? [] : ['cover' => $cover]);
    }

    private function png(string $name = 'cover.png'): UploadedFile
    {
        return $this->uploaded($name, base64_decode(self::PNG, true), 'png');
    }

    private function text(): UploadedFile
    {
        return $this->uploaded('notes.txt', 'plain text', 'txt');
    }

    private function uploaded(string $name, string $contents, string $extension): UploadedFile
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'traecode-cover-src-' . bin2hex(random_bytes(8)) . '.' . $extension;
        file_put_contents($path, $contents);
        $this->sources[] = $path;

        return new UploadedFile($name, $path, filesize($path) ?: 0, UPLOAD_ERR_OK);
    }

    private function moderator(int $id = 9): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'mod@example.com', 'moderador');
    }

    private function request(array $query = []): Request
    {
        return new Request('GET', '/admin/mangas', '127.0.0.1', [], [], [], $query);
    }

    private function admin(int $id = 8): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'admin@example.com', 'admin');
    }
}
