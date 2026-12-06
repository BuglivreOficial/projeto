<?php
namespace Tests\Controllers;

use App\Controllers\Library\StatsController;
use App\Repositories\CommentRepository;
use App\Repositories\FavoriteRepository;
use App\Repositories\RatingRepository;
use App\Repositories\ReadingHistoryRepository;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class StatsControllerTest extends TestCase
{
    private PDO $pdo;
    private StatsController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->controller = new StatsController(
            new FavoriteRepository($this->pdo),
            new ReadingHistoryRepository($this->pdo),
            new CommentRepository($this->pdo),
            new RatingRepository($this->pdo)
        );
    }

    public function testIndexCountsTheLibraryOfTheUser(): void
    {
        $this->pdo->exec('INSERT INTO favorites (user_id, manga_id) VALUES (1, 10), (1, 11), (2, 12)');
        $this->pdo->exec("INSERT INTO reading_history (user_id, manga_id, chapter_number) VALUES (1, 10, '1')");
        $this->pdo->exec("INSERT INTO comments (user_id, manga_id, body) VALUES (1, 10, 'hi'), (1, 11, 'yo')");
        $this->pdo->exec('INSERT INTO ratings (user_id, manga_id, score) VALUES (1, 10, 5)');

        $response = $this->controller->index($this->user());

        $this->assertSame(200, $response->status());
        $this->assertSame(2, $response->data()['favorites']);
        $this->assertSame(1, $response->data()['history']);
        $this->assertSame(2, $response->data()['comments']);
        $this->assertSame(1, $response->data()['ratings']);
    }

    public function testIndexReportsZeroForANewUser(): void
    {
        $response = $this->controller->index($this->user());

        $this->assertSame(0, $response->data()['favorites']);
        $this->assertSame(0, $response->data()['history']);
        $this->assertSame(0, $response->data()['comments']);
        $this->assertSame(0, $response->data()['ratings']);
    }

    private function user(): AuthenticatedUser
    {
        return new AuthenticatedUser(1, 'ana@example.com', 'user');
    }

    /**
     * @return list<string>
     */
    private static function schema(): array
    {
        return [
            'CREATE TABLE favorites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (user_id, manga_id)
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
            'CREATE TABLE comments (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                body TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
            'CREATE TABLE ratings (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                score INTEGER NOT NULL,
                UNIQUE (user_id, manga_id)
            )',
        ];
    }
}
