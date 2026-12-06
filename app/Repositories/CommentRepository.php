<?php
namespace App\Repositories;

use App\Models\Comment;
use PDO;

final class CommentRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Insert a comment and return the stored record.
     * @param int $userId Author
     * @param int $mangaId Manga the comment refers to
     * @param string $body Comment text
     */
    public function create(int $userId, int $mangaId, string $body): Comment
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO comments (user_id, manga_id, body) VALUES (:user_id, :manga_id, :body)'
        );

        $statement->execute(['user_id' => $userId, 'manga_id' => $mangaId, 'body' => $body]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?Comment
    {
        $statement = $this->pdo->prepare(
            'SELECT c.*, u.name AS author_name, u.username AS author_username
             FROM comments c JOIN users u ON u.id = c.user_id
             WHERE c.id = :id LIMIT 1'
        );

        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch());
    }

    /**
     * List a page of comments of a manga, newest first, with the author resolved.
     * @param int $mangaId Manga whose comments are listed
     * @param int $page 1-based page number
     * @param int $perPage Number of comments per page
     * @return array{items: list<Comment>, total: int}
     */
    public function paginate(int $mangaId, int $page, int $perPage): array
    {
        $count = $this->pdo->prepare('SELECT COUNT(*) FROM comments WHERE manga_id = :manga_id');
        $count->execute(['manga_id' => $mangaId]);
        $total = (int) $count->fetchColumn();

        $statement = $this->pdo->prepare(
            'SELECT c.*, u.name AS author_name, u.username AS author_username
             FROM comments c JOIN users u ON u.id = c.user_id
             WHERE c.manga_id = :manga_id
             ORDER BY c.created_at DESC, c.id DESC LIMIT :limit OFFSET :offset'
        );

        $statement->bindValue(':manga_id', $mangaId, PDO::PARAM_INT);
        $statement->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $statement->bindValue(':offset', ($page - 1) * $perPage, PDO::PARAM_INT);
        $statement->execute();

        return [
            'items' => array_map(static fn (array $row): Comment => Comment::fromRow($row), $statement->fetchAll()),
            'total' => $total,
        ];
    }

    /**
     * Permanently remove a comment.
     * @param int $id Primary key
     */
    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM comments WHERE id = :id');

        $statement->execute(['id' => $id]);
    }

    /**
     * Count how many comments a user has published.
     * @param int $userId Author
     */
    public function countByUser(int $userId): int
    {
        $statement = $this->pdo->prepare('SELECT COUNT(*) FROM comments WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?Comment
    {
        return $row === false ? null : Comment::fromRow($row);
    }
}
