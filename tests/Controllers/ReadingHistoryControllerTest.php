<?php
namespace Tests\Controllers;

use App\Controllers\Library\ReadingHistoryController;
use App\Models\Manga;
use App\Repositories\ChapterRepository;
use App\Repositories\MangaRepository;
use App\Repositories\ReadingHistoryRepository;
use App\Requests\UpdateReadingHistoryRequest;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class ReadingHistoryControllerTest extends TestCase
{
    private PDO $pdo;
    private MangaRepository $mangas;
    private ChapterRepository $chapters;
    private ReadingHistoryController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->mangas = new MangaRepository($this->pdo);
        $this->chapters = new ChapterRepository($this->pdo);
        $this->controller = new ReadingHistoryController(
            new ReadingHistoryRepository($this->pdo),
            $this->mangas,
            $this->chapters
        );
    }

    public function testUpdateRecordsTheReadingProgress(): void
    {
        $manga = $this->create('One Piece');
        $chapter = $this->chapters->create($manga->id, '12', null);

        $response = $this->controller->update($this->user(), $this->request('12'), (string) $manga->id);

        $this->assertSame(200, $response->status());
        $this->assertSame($chapter->id, $response->data()['chapter_id']);
        $this->assertSame('12', $response->data()['chapter_number']);
    }

    public function testUpdateReplacesThePreviousProgress(): void
    {
        $manga = $this->create('One Piece');
        $this->chapters->create($manga->id, '12', null);
        $this->chapters->create($manga->id, '13', null);

        $this->controller->update($this->user(), $this->request('12'), (string) $manga->id);
        $this->controller->update($this->user(), $this->request('13'), (string) $manga->id);

        $response = $this->controller->index($this->http(), $this->user());

        $this->assertSame(1, $response->data()['meta']['total']);
        $this->assertSame('13', $response->data()['items'][0]['chapter_number']);
    }

    public function testUpdateRejectsAnUnknownChapter(): void
    {
        $manga = $this->create('One Piece');

        $this->expectException(NotFoundException::class);

        $this->controller->update($this->user(), $this->request('99'), (string) $manga->id);
    }

    public function testIndexListsTheHistoryWithTheManga(): void
    {
        $manga = $this->create('One Piece');
        $this->chapters->create($manga->id, '12', null);
        $this->controller->update($this->user(), $this->request('12'), (string) $manga->id);

        $response = $this->controller->index($this->http(), $this->user());

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['manga']['name']);
        $this->assertSame($manga->id, $response->data()['items'][0]['manga_id']);
    }

    public function testIndexSearchesTheHistoryByName(): void
    {
        $piece = $this->create('One Piece');
        $naruto = $this->create('Naruto');
        $this->chapters->create($piece->id, '12', null);
        $this->chapters->create($naruto->id, '1', null);
        $this->controller->update($this->user(), $this->request('12'), (string) $piece->id);
        $this->controller->update($this->user(), $this->request('1'), (string) $naruto->id);

        $response = $this->controller->index($this->http(['q' => 'piece']), $this->user());

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['manga']['name']);
    }

    public function testDestroyAllClearsTheWholeHistory(): void
    {
        $manga = $this->create('One Piece');
        $this->chapters->create($manga->id, '12', null);
        $this->controller->update($this->user(), $this->request('12'), (string) $manga->id);

        $response = $this->controller->destroyAll($this->user());

        $this->assertSame(200, $response->status());
        $this->assertSame(0, $this->controller->index($this->http(), $this->user())->data()['meta']['total']);
    }

    public function testDestroyRemovesASingleMangaFromTheHistory(): void
    {
        $manga = $this->create('One Piece');
        $this->chapters->create($manga->id, '12', null);
        $this->controller->update($this->user(), $this->request('12'), (string) $manga->id);

        $response = $this->controller->destroy($this->user(), (string) $manga->id);

        $this->assertSame(200, $response->status());
        $this->assertSame(0, $this->controller->index($this->http(), $this->user())->data()['meta']['total']);
    }

    public function testProgressReturnsTheReadingProgressOfAManga(): void
    {
        $manga = $this->create('One Piece');
        $chapter = $this->chapters->create($manga->id, '12', null);
        $this->controller->update($this->user(), $this->request('12'), (string) $manga->id);

        $response = $this->controller->progress($this->user(), $manga->slug);

        $this->assertSame(200, $response->status());
        $this->assertTrue($response->data()['exists']);
        $this->assertSame($chapter->id, $response->data()['chapter_id']);
        $this->assertSame('12', $response->data()['chapter_number']);
    }

    public function testProgressReportsNoProgressForAnUnreadManga(): void
    {
        $manga = $this->create('One Piece');

        $response = $this->controller->progress($this->user(), $manga->slug);

        $this->assertFalse($response->data()['exists']);
        $this->assertNull($response->data()['chapter_number']);
    }

    private function user(): AuthenticatedUser
    {
        return new AuthenticatedUser(1, 'ana@example.com', 'user');
    }

    /**
     * @param array<string, string> $query Query string parameters
     */
    private function http(array $query = []): Request
    {
        return new Request('GET', '/history', '127.0.0.1', [], [], [], $query);
    }

    private function request(string $number): UpdateReadingHistoryRequest
    {
        $request = new UpdateReadingHistoryRequest();
        $request->chapter_number = $number;

        return $request;
    }

    private function create(string $name): Manga
    {
        return $this->mangas->create($name, '/uploads/covers/' . Manga::slugify($name) . '.png', 'Synopsis', Manga::STATUS_IN_PROGRESS, 1, []);
    }

    /**
     * @return list<string>
     */
    private static function schema(): array
    {
        return [
            'CREATE TABLE mangas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                cover TEXT NOT NULL,
                synopsis TEXT NOT NULL,
                status TEXT NOT NULL,
                author_id INTEGER NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1
            )',
            'CREATE TABLE manga_categories (
                manga_id INTEGER NOT NULL,
                category_id INTEGER NOT NULL,
                PRIMARY KEY (manga_id, category_id)
            )',
            'CREATE TABLE manga_titles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                type TEXT NOT NULL DEFAULT \'synonym\',
                UNIQUE (manga_id, title)
            )',
            'CREATE TABLE search_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                operation TEXT NOT NULL
            )',
            'CREATE TABLE chapters (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                number TEXT NOT NULL,
                title TEXT NULL,
                pages_count INTEGER NOT NULL DEFAULT 0
            )',
            'CREATE TABLE reading_history (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                chapter_id INTEGER NULL,
                chapter_number TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (user_id, manga_id)
            )',
        ];
    }
}
