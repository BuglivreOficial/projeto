<?php
namespace App\Repositories;

use App\Models\Notification;
use PDO;

final class NotificationRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Deliver a notification to every user who favorited the manga, in one statement.
     * The timestamp is written explicitly so the application timezone is authoritative on both
     * MySQL and SQLite. Returns how many notifications were created.
     * @param int $mangaId Manga the notification refers to
     * @param int|null $chapterId Chapter that triggered the notification
     * @param string $type Notification kind
     */
    public function fanOutToFavorites(int $mangaId, ?int $chapterId, string $type): int
    {
        // Native prepared statements reject a named placeholder used twice, so the inserted value
        // and the guard subquery use distinct names for the same id.
        $statement = $this->pdo->prepare(
            'INSERT INTO notifications (user_id, manga_id, chapter_id, type, created_at)
             SELECT f.user_id, :new_manga_id, :new_chapter_id, :type, :created_at
             FROM favorites f
             WHERE f.manga_id = :fav_manga_id'
        );

        $statement->execute([
            'new_manga_id' => $mangaId,
            'new_chapter_id' => $chapterId,
            'type' => $type,
            'created_at' => date('Y-m-d H:i:s'),
            'fav_manga_id' => $mangaId,
        ]);

        return $statement->rowCount();
    }

    /**
     * List a page of the user notifications, most recent first, with the manga and chapter resolved.
     * @param int $userId Recipient
     * @param int $page 1-based page number
     * @param int $perPage Number of notifications per page
     * @return array{items: list<Notification>, total: int}
     */
    public function paginate(int $userId, int $page, int $perPage): array
    {
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = :user_id');
        $count->execute(['user_id' => $userId]);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT n.*, m.name AS manga_name, m.slug AS manga_slug, m.cover AS manga_cover,
                    c.number AS chapter_number
             FROM notifications n
             JOIN mangas m ON m.id = n.manga_id
             LEFT JOIN chapters c ON c.id = n.chapter_id
             WHERE n.user_id = :user_id
             ORDER BY n.created_at DESC, n.id DESC LIMIT :limit OFFSET :offset'
        );

        $statement->bindValue(':user_id', $userId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map(static fn (array $row): Notification => Notification::fromRow($row), $statement->fetchAll()),
            'total' => $total,
        ];
    }

    /**
     * Count the notifications the user has not read yet.
     * @param int $userId Recipient
     */
    public function countUnread(int $userId): int
    {
        $statement = $this->pdo->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * Mark a single notification of the user as read; repeating it is a no-op.
     * Returns false when the notification does not belong to the user.
     * @param int $userId Recipient
     * @param int $id Notification to mark
     */
    public function markRead(int $userId, int $id): bool
    {
        $existing = $this->pdo->prepare(
            'SELECT 1 FROM notifications WHERE id = :id AND user_id = :user_id LIMIT 1'
        );
        $existing->execute(['id' => $id, 'user_id' => $userId]);

        if ($existing->fetch() === false) {
            return false;
        }

        $statement = $this->pdo->prepare(
            'UPDATE notifications SET read_at = :read_at
             WHERE id = :id AND user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute([
            'read_at' => date('Y-m-d H:i:s'),
            'id' => $id,
            'user_id' => $userId,
        ]);

        return true;
    }

    /**
     * Mark every unread notification of the user as read. Returns how many were updated.
     * @param int $userId Recipient
     */
    public function markAllRead(int $userId): int
    {
        $statement = $this->pdo->prepare(
            'UPDATE notifications SET read_at = :read_at WHERE user_id = :user_id AND read_at IS NULL'
        );
        $statement->execute(['read_at' => date('Y-m-d H:i:s'), 'user_id' => $userId]);

        return $statement->rowCount();
    }
}
