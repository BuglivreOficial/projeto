<?php
namespace Tests\Repositories;

use App\Models\Notification;
use App\Repositories\NotificationRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class NotificationRepositoryTest extends TestCase
{
    private PDO $pdo;
    private NotificationRepository $repository;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->repository = new NotificationRepository($this->pdo);
    }

    public function testFanOutToFavoritesCreatesOneNotificationPerFollower(): void
    {
        $this->manga(1, 'One Piece');
        $this->chapter(10, 1, '1');
        $this->favorite(1, 1);
        $this->favorite(2, 1);

        $created = $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);

        $this->assertSame(2, $created);
        $this->assertSame(2, (int) $this->pdo->query('SELECT COUNT(*) FROM notifications')->fetchColumn());
    }

    public function testFanOutToFavoritesIgnoresFavoritesOfOtherMangas(): void
    {
        $this->manga(1, 'One Piece');
        $this->manga(2, 'Naruto');
        $this->chapter(10, 1, '1');
        $this->favorite(1, 1);
        $this->favorite(2, 2);

        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);

        $statement = $this->pdo->query('SELECT user_id FROM notifications');
        $this->assertSame([1], array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function testPaginateResolvesTheMangaAndChapterNewestFirst(): void
    {
        $this->manga(1, 'One Piece');
        $this->chapter(10, 1, '1');
        $this->chapter(11, 1, '2');
        $this->favorite(1, 1);

        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);
        $this->repository->fanOutToFavorites(1, 11, Notification::TYPE_CHAPTER_PUBLISHED);

        $result = $this->repository->paginate(1, 1, 20);

        $this->assertSame(2, $result['total']);
        $this->assertCount(2, $result['items']);
        $this->assertInstanceOf(Notification::class, $result['items'][0]);
        $this->assertSame('2', $result['items'][0]->chapterNumber);
        $this->assertSame('One Piece', $result['items'][0]->mangaName);
        $this->assertSame('one-piece', $result['items'][0]->mangaSlug);
    }

    public function testCountUnreadCountsOnlyUnreadNotifications(): void
    {
        $this->manga(1, 'One Piece');
        $this->chapter(10, 1, '1');
        $this->favorite(1, 1);
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);

        $this->assertSame(1, $this->repository->countUnread(1));

        $this->repository->markAllRead(1);

        $this->assertSame(0, $this->repository->countUnread(1));
    }

    public function testMarkReadMarksASingleNotificationAndReportsMissingOnes(): void
    {
        $this->manga(1, 'One Piece');
        $this->chapter(10, 1, '1');
        $this->favorite(1, 1);
        $this->favorite(2, 1);
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);

        $id = (int) $this->pdo->query('SELECT id FROM notifications WHERE user_id = 1')->fetchColumn();

        $this->assertTrue($this->repository->markRead(1, $id));
        $this->assertSame(0, $this->repository->countUnread(1));

        // Another user cannot mark it, and a missing id is reported as absent.
        $this->assertFalse($this->repository->markRead(2, $id));
        $this->assertFalse($this->repository->markRead(1, 999));
    }

    public function testMarkAllReadReturnsHowManyWereUpdated(): void
    {
        $this->manga(1, 'One Piece');
        $this->chapter(10, 1, '1');
        $this->chapter(11, 1, '2');
        $this->favorite(1, 1);
        $this->repository->fanOutToFavorites(1, 10, Notification::TYPE_CHAPTER_PUBLISHED);
        $this->repository->fanOutToFavorites(1, 11, Notification::TYPE_CHAPTER_PUBLISHED);

        $this->assertSame(2, $this->repository->markAllRead(1));
        $this->assertSame(0, $this->repository->markAllRead(1));
    }

    private function manga(int $id, string $name): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO mangas (id, name, slug, cover, synopsis, status, author_id, is_active)
             VALUES (:id, :name, :slug, :cover, :synopsis, :status, 1, 1)'
        );
        $statement->execute([
            'id' => $id,
            'name' => $name,
            'slug' => strtolower(str_replace(' ', '-', $name)),
            'cover' => '/uploads/covers/' . $id . '.png',
            'synopsis' => 'Synopsis',
            'status' => 'andamento',
        ]);
    }

    private function chapter(int $id, int $mangaId, string $number): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO chapters (id, manga_id, number, title, pages_count) VALUES (:id, :manga_id, :number, NULL, 3)'
        );
        $statement->execute(['id' => $id, 'manga_id' => $mangaId, 'number' => $number]);
    }

    private function favorite(int $userId, int $mangaId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO favorites (user_id, manga_id) VALUES (:user_id, :manga_id)'
        );
        $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId]);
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
