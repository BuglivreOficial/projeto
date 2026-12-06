<?php
namespace Core\Search;

use RuntimeException;

/**
 * Meilisearch backend over its REST API. It is driven directly with cURL, so the project keeps no
 * extra dependency; the index stores one document per manga with its alternative titles, the
 * filterable facets and the attributes used for ranking.
 */
final class MeilisearchEngine implements SearchEngine
{
    /**
     * @param string $host Base URL of the Meilisearch server
     * @param string $index Index (collection) name
     * @param string $key API key; empty when the server runs without authentication
     * @param int $timeout Request timeout in seconds
     * @param array $synonyms Global synonym groups indexed by indexed term
     */
    public function __construct(
        private string $host,
        private string $index = 'mangas',
        private string $key = '',
        private int $timeout = 3,
        private array $synonyms = []
    ) {}

    public function setup(): void
    {
        $created = $this->send('POST', '/indexes', ['uid' => $this->index, 'primaryKey' => 'id']);

        if (!in_array($created['status'], [200, 201, 202, 409], true)) {
            throw new RuntimeException('Unable to create the search index: HTTP ' . $created['status']);
        }

        $this->request('PATCH', '/indexes/' . $this->index . '/settings', [
            'searchableAttributes' => ['name', 'titles', 'synopsis'],
            'filterableAttributes' => ['category_ids', 'author_id', 'status', 'active'],
            'sortableAttributes' => ['id'],
            'synonyms' => (object) $this->synonyms,
        ]);
    }

    public function index(array $documents): void
    {
        if ($documents === []) {
            return;
        }

        $this->request('POST', '/indexes/' . $this->index . '/documents?primaryKey=id', array_values($documents));
    }

    public function delete(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $this->request('POST', '/indexes/' . $this->index . '/documents/delete-batch', array_values($ids));
    }

    public function search(string $query, array $filters, int $page, int $perPage): array
    {
        $result = $this->request('POST', '/indexes/' . $this->index . '/search', [
            'q' => $query,
            'limit' => $perPage,
            'offset' => ($page - 1) * $perPage,
            'filter' => $this->filterExpression($filters),
            'attributesToRetrieve' => ['id'],
        ]);

        $hits = is_array($result['hits'] ?? null) ? $result['hits'] : [];
        $ids = array_values(array_map('intval', array_column($hits, 'id')));

        return [
            'ids' => $ids,
            'total' => (int) ($result['estimatedTotalHits'] ?? count($ids)),
        ];
    }

    public function isAvailable(): bool
    {
        try {
            return ($this->send('GET', '/health')['status']) === 200;
        } catch (RuntimeException) {
            return false;
        }
    }

    /**
     * Block until the server has processed every pending task (used by the reindex command, so the
     * index is searchable right after it returns).
     */
    public function waitForPendingTasks(int $timeoutSeconds = 30): void
    {
        $deadline = microtime(true) + $timeoutSeconds;

        while (microtime(true) < $deadline) {
            $result = $this->request('GET', '/tasks?statuses=enqueued,processing&limit=1');

            if (($result['total'] ?? 0) === 0) {
                return;
            }

            usleep(100_000);
        }
    }

    /**
     * Build the Meilisearch filter expression from the catalog filters: the active flag is always
     * applied, the remaining facets only when present.
     * @param array $filters Filter values (categoryIds, authorId, status)
     */
    private function filterExpression(array $filters): string
    {
        $conditions = ['active = true'];

        $categoryIds = $filters['categoryIds'] ?? null;

        if (is_array($categoryIds) && $categoryIds !== []) {
            $ids = implode(', ', array_map(static fn ($id): string => (string) (int) $id, $categoryIds));
            $conditions[] = 'category_ids IN [' . $ids . ']';
        }

        if (($filters['authorId'] ?? null) !== null) {
            $conditions[] = 'author_id = ' . (int) $filters['authorId'];
        }

        if ((string) ($filters['status'] ?? '') !== '') {
            $conditions[] = "status = '" . addslashes((string) $filters['status']) . "'";
        }

        return implode(' AND ', $conditions);
    }

    /**
     * Perform a request and throw when the server answers an error status.
     * @param string $method HTTP method
     * @param string $path Path appended to the base URL
     * @param array|null $payload JSON body, omitted when null
     * @return array Decoded JSON response
     */
    private function request(string $method, string $path, ?array $payload = null): array
    {
        $response = $this->send($method, $path, $payload);

        if ($response['status'] >= 400) {
            throw new RuntimeException('Search request failed with HTTP ' . $response['status'] . ': ' . $response['raw']);
        }

        return $response['data'];
    }

    /**
     * Perform a request and return the raw status along with the decoded body.
     * @param string $method HTTP method
     * @param string $path Path appended to the base URL
     * @param array|null $payload JSON body, omitted when null
     * @return array{status: int, data: array, raw: string}
     */
    private function send(string $method, string $path, ?array $payload = null): array
    {
        $handle = curl_init($this->host . $path);

        $headers = ['Content-Type: application/json'];

        if ($this->key !== '') {
            $headers[] = 'Authorization: Bearer ' . $this->key;
        }

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => $this->timeout,
            CURLOPT_TIMEOUT => $this->timeout,
        ]);

        if ($payload !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }

        $body = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($body === false) {
            throw new RuntimeException('Search request failed: ' . $error);
        }

        $decoded = json_decode((string) $body, true);

        return ['status' => $status, 'data' => is_array($decoded) ? $decoded : [], 'raw' => (string) $body];
    }
}
