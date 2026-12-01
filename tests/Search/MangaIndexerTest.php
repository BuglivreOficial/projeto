<?php
namespace Tests\Search;

use App\Models\Manga;
use App\Models\MangaTitle;
use App\Repositories\MangaRepository;
use App\Repositories\SearchOutboxRepository;
use App\Search\MangaIndexer;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySearchEngine;

final class MangaIndexerTest extends TestCase
{
    private PDO $pdo;
    private MangaRepository $mangas;
    private SearchOutboxRepository $outbox;
    private ArraySearchEngine $engine;
    private MangaIndexer $indexer;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->exec(
            'CREATE TABLE mangas (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                cover TEXT NOT NULL,
                synopsis TEXT NOT NULL,
                status TEXT NOT NULL,
                author_id INTEGER NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE manga_categories (
                manga_id INTEGER NOT NULL,
                category_id INTEGER NOT NULL,
                PRIMARY KEY (manga_id, category_id)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE manga_titles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                title TEXT NOT NULL,
                type TEXT NOT NULL DEFAULT \'synonym\',
                UNIQUE (manga_id, title)
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE search_outbox (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                manga_id INTEGER NOT NULL,
                operation TEXT NOT NULL
            )'
        );

        $this->mangas = new MangaRepository($this->pdo);
        $this->outbox = new SearchOutboxRepository($this->pdo);
        $this->engine = new ArraySearchEngine();
        $this->indexer = new MangaIndexer($this->mangas, $this->outbox, $this->engine);
    }

    public function testReindexConfiguresTheIndexAndIndexesEveryManga(): void
    {
        $this->create('One Piece');
        $this->create('Naruto');

        $indexed = $this->indexer->reindex();

        $this->assertTrue($this->engine->setupCalled);
        $this->assertSame(2, $indexed);
        $this->assertCount(2, $this->engine->documents);
    }

    public function testReindexKeepsInactiveMangasInTheIndex(): void
    {
        $manga = $this->create('One Piece');
        $this->mangas->deactivate($manga->id);

        $this->indexer->reindex();

        $this->assertFalse($this->engine->documents[$manga->id]['active']);
    }

    public function testDocumentCarriesTheTitlesAndTheFacets(): void
    {
        $manga = $this->create('Shingeki no Kyojin', [1, 2], [
            new MangaTitle('Attack on Titan', MangaTitle::TYPE_ENGLISH),
            new MangaTitle('AoT', MangaTitle::TYPE_ABBREVIATION),
        ]);

        $this->indexer->reindex();

        $document = $this->engine->documents[$manga->id];

        $this->assertSame('Shingeki no Kyojin', $document['name']);
        $this->assertSame(['Attack on Titan', 'AoT'], $document['titles']);
        $this->assertSame([1, 2], $document['category_ids']);
        $this->assertTrue($document['active']);
    }

    public function testSyncAppliesPendingUpsertsAndPurgesTheOutbox(): void
    {
        $manga = $this->create('One Piece');

        $processed = $this->indexer->sync();

        $this->assertSame(1, $processed);
        $this->assertArrayHasKey($manga->id, $this->engine->documents);
        $this->assertSame([], $this->outbox->pending());
    }

    public function testSyncCollapsesRepeatedOperationsForTheSameManga(): void
    {
        $manga = $this->create('One Piece');
        $this->mangas->update($manga->id, 'One Piece Red', '/c.png', 'S', Manga::STATUS_COMPLETED, 1);

        $processed = $this->indexer->sync();

        $this->assertSame(2, $processed);
        $this->assertCount(1, $this->engine->documents);
        $this->assertSame('One Piece Red', $this->engine->documents[$manga->id]['name']);
    }

    public function testSyncRemovesAMangaThatWasDeleted(): void
    {
        $manga = $this->create('One Piece');
        $this->indexer->sync();

        $this->mangas->delete($manga->id);
        $this->indexer->sync();

        $this->assertSame([$manga->id], $this->engine->deleted);
        $this->assertArrayNotHasKey($manga->id, $this->engine->documents);
    }

    public function testSyncReturnsZeroWhenTheOutboxIsEmpty(): void
    {
        $this->assertSame(0, $this->indexer->sync());
    }

    public function testSyncDropsAMangaThatNoLongerExists(): void
    {
        $statement = $this->pdo->prepare('INSERT INTO search_outbox (manga_id, operation) VALUES (:id, :operation)');
        $statement->execute(['id' => 999, 'operation' => 'upsert']);

        $processed = $this->indexer->sync();

        $this->assertSame(1, $processed);
        $this->assertSame([999], $this->engine->deleted);
        $this->assertSame([], $this->engine->documents);
    }

    /**
     * @param list<int> $categoryIds
     * @param list<MangaTitle> $titles
     */
    private function create(string $name, array $categoryIds = [], array $titles = []): Manga
    {
        return $this->mangas->create(
            $name,
            '/uploads/covers/' . Manga::slugify($name) . '.png',
            'Synopsis of ' . $name,
            Manga::STATUS_IN_PROGRESS,
            1,
            $categoryIds,
            $titles
        );
    }
}
