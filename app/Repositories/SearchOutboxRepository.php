<?php
namespace App\Repositories;

use PDO;

/**
 * Read side of the search outbox. The administration flows only append operations; this repository
 * lets the "search:sync" command drain and purge them outside the request.
 */
final class SearchOutboxRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Oldest pending operations, in insertion order.
     * @param int $limit Maximum number of operations to fetch
     * @return list<array{id: int, manga_id: int, operation: string}> Pending operations
     */
    public function pending(int $limit = 500): array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, manga_id, operation FROM search_outbox ORDER BY id LIMIT :limit'
        );
        $statement->bindValue(':limit', $limit, PDO::PARAM_INT);
        $statement->execute();

        return array_map(
            static fn (array $row): array => [
                'id' => (int) $row['id'],
                'manga_id' => (int) $row['manga_id'],
                'operation' => (string) $row['operation'],
            ],
            $statement->fetchAll()
        );
    }

    /**
     * Remove the operations already applied to the index.
     * @param list<int> $ids Outbox row ids to purge
     */
    public function purge(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $statement = $this->pdo->prepare('DELETE FROM search_outbox WHERE id IN (' . $placeholders . ')');
        $statement->execute(array_map('intval', $ids));
    }
}
