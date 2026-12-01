<?php
namespace Tests\Support;

use Core\Search\SearchEngine;
use RuntimeException;

/**
 * In-memory SearchEngine used by the tests: it records the indexed documents and the deletions, and
 * answers the configured ids, so the indexer and the catalog can be exercised without a server.
 */
final class ArraySearchEngine implements SearchEngine
{
    /** @var array<int, array> Documents currently indexed, keyed by id */
    public array $documents = [];

    /** @var list<int> Ids passed to delete() */
    public array $deleted = [];

    public bool $setupCalled = false;

    /** @var list<int> Ids returned by search() */
    public array $resultIds = [];

    /** Total reported by search() */
    public int $resultTotal = 0;

    /** When true, search() fails, to exercise the MySQL fallback */
    public bool $failSearch = false;

    public function setup(): void
    {
        $this->setupCalled = true;
    }

    public function index(array $documents): void
    {
        foreach ($documents as $document) {
            $this->documents[(int) $document['id']] = $document;
        }
    }

    public function delete(array $ids): void
    {
        foreach ($ids as $id) {
            $this->deleted[] = (int) $id;
            unset($this->documents[(int) $id]);
        }
    }

    public function search(string $query, array $filters, int $page, int $perPage): array
    {
        if ($this->failSearch) {
            throw new RuntimeException('search engine is down');
        }

        return ['ids' => $this->resultIds, 'total' => $this->resultTotal];
    }

    public function isAvailable(): bool
    {
        return !$this->failSearch;
    }
}
