<?php
namespace Tests\Controllers;

use App\Controllers\Library\NotificationController;
use App\Models\Notification;
use App\Repositories\NotificationRepository;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class NotificationControllerTest extends TestCase
{
    private PDO $pdo;
    private NotificationRepository $repository;
    private NotificationController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->pdo->exec(
            'INSERT INTO mangas (id, name, slug, cover, synopsis, status, author_id, is_active)
             VALUES (1, \'One Piece\', \'one-piece\', \'/uploads/covers/1.png\', \'Synopsis\', \'andamento\', 1, 1)'
        );
        $this->pdo->exec('INSERT INTO chapters (id, manga_id, number, title, pages_count) VALUES (10, 1, \'1\', NULL, 3)');
        $this->pdo->exec('INSERT INTO favorites (user_id, manga_id) VALUES (1, 1), (2, 1)');

        $this->repository = new NotificationRepository($this->pdo);
        $this->controller = new NotificationController($this->repository);
    }

    public function testIndexListsTheNotificationsWithTheUnreadCount(): void
    {
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);

        $response = $this->controller->index($this->request(), $this->user());

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['manga']['name']);
        $this->assertSame('1', $response->data()['items'][0]['chapter_number']);
        $this->assertFalse($response->data()['items'][0]['read']);
        $this->assertSame(1, $response->data()['unread']);
    }

    public function testIndexOnlyReturnsTheNotificationsOfTheUser(): void
    {
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);

        $response = $this->controller->index($this->request(), new AuthenticatedUser(2, 'bob@example.com', 'user'));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame(1, $response->data()['meta']['total']);
    }

    public function testReadMarksASingleNotification(): void
    {
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);
        $id = (int) $this->pdo->query('SELECT id FROM notifications WHERE user_id = 1')->fetchColumn();

        $response = $this->controller->read($this->user(), (string) $id);

        $this->assertSame(200, $response->status());
        $this->assertSame(0, $this->repository->countUnread(1));
    }

    public function testReadRejectsANotificationOfAnotherUser(): void
    {
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);
        $id = (int) $this->pdo->query('SELECT id FROM notifications WHERE user_id = 1')->fetchColumn();

        $this->expectException(NotFoundException::class);

        $this->controller->read(new AuthenticatedUser(2, 'bob@example.com', 'user'), (string) $id);
    }

    public function testReadRejectsAnUnknownNotification(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->read($this->user(), '999');
    }

    public function testReadAllMarksEveryNotification(): void
    {
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);

        $response = $this->controller->readAll($this->user());

        $this->assertSame(200, $response->status());
        $this->assertSame(1, $response->data()['marked']);
        $this->assertSame(0, $this->repository->countUnread(1));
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
        return new Request('GET', '/notifications', '127.0.0.1', [], [], [], $query);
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
            'CREATE TABLE chapters (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                number TEXT NOT NULL,
                title TEXT NULL,
                pages_count INTEGER NOT NULL DEFAULT 0
            )',
            'CREATE TABLE favorites (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (user_id, manga_id)
            )',
            'CREATE TABLE notifications (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                manga_id INTEGER NOT NULL,
                chapter_id INTEGER NULL,
                type TEXT NOT NULL DEFAULT \'chapter_published\',
                read_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
        ];
    }
}
