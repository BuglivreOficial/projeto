<?php
namespace Tests\Controllers;

use App\Controllers\Catalog\RatingController;
use App\Models\Manga;
use App\Repositories\MangaRepository;
use App\Repositories\RatingRepository;
use App\Requests\RateMangaRequest;
use Core\Exceptions\NotFoundException;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class RatingControllerTest extends TestCase
{
    private PDO $pdo;
    private MangaRepository $mangas;
    private RatingController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->mangas = new MangaRepository($this->pdo);
        $this->controller = new RatingController($this->mangas, new RatingRepository($this->pdo));
    }

    public function testRateStoresTheScoreAndReturnsTheSummary(): void
    {
        $manga = $this->create('One Piece');

        $response = $this->controller->rate($this->user(1), $this->request(5), $manga->slug);

        $this->assertSame(200, $response->status());
        $this->assertSame(5, $response->data()['score']);
        $this->assertSame(5.0, $response->data()['average']);
        $this->assertSame(1, $response->data()['count']);
    }

    public function testRateAgainReplacesThePreviousScore(): void
    {
        $manga = $this->create('One Piece');

        $this->controller->rate($this->user(1), $this->request(5), $manga->slug);
        $response = $this->controller->rate($this->user(1), $this->request(2), $manga->slug);

        $this->assertSame(2, $response->data()['score']);
        $this->assertSame(2.0, $response->data()['average']);
        $this->assertSame(1, $response->data()['count']);
        $this->assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM ratings')->fetchColumn());
    }

    public function testRateAveragesAcrossUsers(): void
    {
        $manga = $this->create('One Piece');

        $this->controller->rate($this->user(1), $this->request(5), $manga->slug);
        $response = $this->controller->rate($this->user(2), $this->request(4), $manga->slug);

        $this->assertSame(4.5, $response->data()['average']);
        $this->assertSame(2, $response->data()['count']);
    }

    public function testRateRejectsAnUnknownManga(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->rate($this->user(1), $this->request(5), 'missing');
    }

    public function testShowReturnsTheScoreOfTheUserAndTheSummary(): void
    {
        $manga = $this->create('One Piece');
        $this->controller->rate($this->user(1), $this->request(5), $manga->slug);
        $this->controller->rate($this->user(2), $this->request(3), $manga->slug);

        $response = $this->controller->show($this->user(1), $manga->slug);

        $this->assertSame(200, $response->status());
        $this->assertSame(5, $response->data()['score']);
        $this->assertSame(4.0, $response->data()['average']);
        $this->assertSame(2, $response->data()['count']);
    }

    public function testShowReportsNoScoreForAnUnratedUser(): void
    {
        $manga = $this->create('One Piece');

        $response = $this->controller->show($this->user(1), $manga->slug);

        $this->assertNull($response->data()['score']);
        $this->assertNull($response->data()['average']);
        $this->assertSame(0, $response->data()['count']);
    }

    private function user(int $id): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'user' . $id . '@example.com', 'user');
    }

    private function request(int $score): RateMangaRequest
    {
        $request = new RateMangaRequest();
        $request->score = $score;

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
            'CREATE TABLE ratings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                score INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (user_id, manga_id)
            )',
        ];
    }
}
