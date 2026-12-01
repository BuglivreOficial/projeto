<?php
namespace Core\Search;

/**
 * Full-text search backend. Implementations return the matching document ids ordered by relevance,
 * together with the total number of matches, so the caller can hydrate them from the source of truth.
 */
interface SearchEngine
{
    /**
     * Ensure the index exists and carries the configured settings.
     */
    public function setup(): void;

    /**
     * Index (or replace) documents.
     * @param list<array> $documents Documents, each carrying an "id" field
     */
    public function index(array $documents): void;

    /**
     * Remove documents by id.
     * @param list<int|string> $ids Document ids to remove
     */
    public function delete(array $ids): void;

    /**
     * Search the index.
     * @param string $query User query
     * @param array $filters Filter values (categoryId, authorId, status); absent keys are ignored
     * @param int $page 1-based page number
     * @param int $perPage Page size
     * @return array{ids: list<int>, total: int} Matching ids ordered by relevance, and the total of matches
     */
    public function search(string $query, array $filters, int $page, int $perPage): array;

    /**
     * Whether the engine answers a health check; used to decide the MySQL fallback.
     */
    public function isAvailable(): bool;
}
