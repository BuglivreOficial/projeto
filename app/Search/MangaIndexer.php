<?php
namespace App\Search;

use App\Models\Manga;
use App\Models\MangaTitle;
use App\Repositories\MangaRepository;
use App\Repositories\SearchOutboxRepository;
use Core\Search\SearchEngine;

/**
 * Keeps the search index in sync with the MySQL source of truth. It is driven by the console
 * commands: "reindex" rebuilds the whole index, "sync" drains the outbox written by the
 * administration. The index is always derived: MySQL stays authoritative.
 */
final class MangaIndexer
{
    /** Number of documents index per request (and outbox rows drained per run). */
    private const BATCH = 500;

    public function __construct(
        private MangaRepository $mangas,
        private SearchOutboxRepository $outbox,
        private SearchEngine $engine
    ) {}

    /**
     * Create the index with its settings and index every manga (active and inactive alike, since the
     * active flag is a filter on the document).
     * @return int Number of indexed documents
     */
    public function reindex(): int
    {
        $this->engine->setup();

        $documents = array_map(
            fn (Manga $manga): array => $this->document($manga),
            $this->mangas->all()
        );

        foreach (array_chunk($documents, self::BATCH) as $chunk) {
            $this->engine->index($chunk);
        }

        return count($documents);
    }

    /**
     * Apply the pending outbox operations to the index and purge the ones already applied. Several
     * operations on the same manga collapse into the latest one, so a create followed by a delete
     * never leaves a stale document.
     * @return int Number of outbox operations processed
     */
    public function sync(): int
    {
        $rows = $this->outbox->pending(self::BATCH);

        if ($rows === []) {
            return 0;
        }

        $upserts = [];
        $deletes = [];
        $processed = [];

        foreach ($rows as $row) {
            $processed[] = $row['id'];

            if ($row['operation'] === 'delete') {
                $deletes[$row['manga_id']] = true;
                unset($upserts[$row['manga_id']]);
            } else {
                $upserts[$row['manga_id']] = true;
                unset($deletes[$row['manga_id']]);
            }
        }

        $documents = [];

        foreach (array_keys($upserts) as $mangaId) {
            $manga = $this->mangas->findById($mangaId);

            if ($manga === null) {
                $deletes[$mangaId] = true;
            } else {
                $documents[] = $this->document($manga);
            }
        }

        if ($documents !== []) {
            $this->engine->index($documents);
        }

        if ($deletes !== []) {
            $this->engine->delete(array_keys($deletes));
        }

        $this->outbox->purge($processed);

        return count($processed);
    }

    /**
     * Search document of a manga: the display name, the alternative titles and the filterable facets.
     */
    public function document(Manga $manga): array
    {
        return [
            'id' => $manga->id,
            'name' => $manga->name,
            'titles' => array_map(static fn (MangaTitle $title): string => $title->title, $manga->titles),
            'synopsis' => $manga->synopsis,
            'category_ids' => $manga->categoryIds,
            'author_id' => $manga->authorId,
            'status' => $manga->status,
            'active' => $manga->active,
        ];
    }
}
