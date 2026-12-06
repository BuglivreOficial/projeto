<?php
namespace Tests\Controllers;

use App\Controllers\Library\FavoriteController;
use App\Models\Manga;
use App\Repositories\FavoriteRepository;
use App\Repositories\MangaRepository;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class FavoriteControllerTest extends TestCase
{
    private PDO $pdo;
    private MangaRepository $mangas;
    private FavoriteController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->mangas = new MangaRepository($this->pdo);
        $this->controller = new FavoriteController(new FavoriteRepository($this->pdo), $this->mangas);
    }

    public function testStoreAddsAMangaToTheFavorites(): void
    {
        $manga = $this->create('One Piece');

        $response = $this->controller->store($this->user(), (string) $manga->id);

        $this->assertSame(201, $response->status());
        $this->assertSame('One Piece', $response->data()['name']);
        $this->assertTrue((new FavoriteRepository($this->pdo))->exists(1, $manga->id));
    }

    public function testStoreIsIdempotent(): void
    {
        $manga = $this->create('One Piece');

        $this->controller->store($this->user(), (string) $manga->id);
        $this->controller->store($this->user(), (string) $manga->id);

        $this->assertSame(1, $this->countFavorites());
    }

    public function testIndexListsTheFavoriteMangas(): void
    {
        $manga = $this->create('One Piece');
        $this->controller->store($this->user(), (string) $manga->id);

        $response = $this->controller->index($this->request(), $this->user());

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['name']);
        $this->assertSame(1, $response->data()['meta']['total']);
    }

    public function testIndexSearchesTheFavoritesByName(): void
    {
        $piece = $this->create('One Piece');
        $naruto = $this->create('Naruto');
        $this->controller->store($this->user(), (string) $piece->id);
        $this->controller->store($this->user(), (string) $naruto->id);

        $response = $this->controller->index($this->request(['q' => 'piece']), $this->user());

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['name']);
    }

    public function testIndexSortsTheFavoritesByTitle(): void
    {
        $akira = $this->create('Akira');
        $zoro = $this->create('Zoro');
        $this->controller->store($this->user(), (string) $akira->id);
        $this->controller->store($this->user(), (string) $zoro->id);

        $response = $this->controller->index($this->request(['sort' => 'title']), $this->user());

        $this->assertSame('Akira', $response->data()['items'][0]['name']);
        $this->assertSame('Zoro', $response->data()['items'][1]['name']);
    }

    public function testDestroyRemovesAMangaFromTheFavorites(): void
    {
        $manga = $this->create('One Piece');
        $this->controller->store($this->user(), (string) $manga->id);

        $response = $this->controller->destroy($this->user(), (string) $manga->id);

        $this->assertSame(200, $response->status());
        $this->assertSame(0, $this->countFavorites());
    }

    public function testStoreRejectsAnUnknownManga(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->store($this->user(), '999');
    }

    private function user(): AuthenticatedUser
    {
        return new AuthenticatedUser(1, 'ana@example.com', 'user');
    }

    /**
     * @param array<string, string> $query Query string parameters
     */
    private function request(array $query = []): Request
    {
        return new Request('GET', '/favorites', '127.0.0.1', [], [], [], $query);
    }

    private function countFavorites(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM favorites')->fetchColumn();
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
            'CREATE TABLE favorites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (user_id, manga_id)
            )',
        ];
    }
}
