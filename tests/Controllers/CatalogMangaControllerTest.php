<?php
namespace Tests\Controllers;

use App\Controllers\Catalog\MangaController;
use App\Models\Manga;
use App\Models\MangaTitle;
use App\Repositories\AuthorRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\MangaRepository;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArraySearchEngine;

final class CatalogMangaControllerTest extends TestCase
{
    private PDO $pdo;
    private MangaRepository $mangas;
    private CategoryRepository $categories;
    private MangaController $controller;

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
        $this->pdo->exec(
            'CREATE TABLE categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE authors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->mangas = new MangaRepository($this->pdo);
        $this->categories = new CategoryRepository($this->pdo);
        $this->controller = new MangaController($this->mangas, new AuthorRepository($this->pdo), $this->categories);
    }

    public function testIndexListsActiveMangasWithMeta(): void
    {
        $this->create('One Piece');
        $hidden = $this->create('Naruto');
        $this->mangas->deactivate($hidden->id);

        $response = $this->controller->index($this->request());

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['name']);
        $this->assertSame(
            ['total' => 1, 'page' => 1, 'per_page' => 20, 'last_page' => 1],
            $response->data()['meta']
        );
    }

    public function testIndexSearchesByName(): void
    {
        $this->create('One Piece');
        $this->create('Naruto');

        $response = $this->controller->index($this->request(['q' => 'piece']));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['name']);
    }

    public function testIndexSearchesByAlternativeTitle(): void
    {
        $this->create('Shingeki no Kyojin', [], 1, [new MangaTitle('Attack on Titan')]);
        $this->create('Naruto');

        $response = $this->controller->index($this->request(['q' => 'Titan']));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('Shingeki no Kyojin', $response->data()['items'][0]['name']);
    }

    public function testIndexSearchesThroughTheEngineWhenConfigured(): void
    {
        $manga = $this->create('One Piece');
        $this->create('Naruto');

        $engine = new ArraySearchEngine();
        $engine->resultIds = [$manga->id];
        $engine->resultTotal = 1;

        $response = $this->engineController($engine)->index($this->request(['q' => 'wan pisu']));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['name']);
        $this->assertSame(1, $response->data()['meta']['total']);
    }

    public function testIndexKeepsTheEngineHitOrder(): void
    {
        $first = $this->create('One Piece');
        $second = $this->create('Naruto');
        $third = $this->create('Bleach');

        $engine = new ArraySearchEngine();
        $engine->resultIds = [$third->id, $first->id, $second->id];
        $engine->resultTotal = 3;

        $response = $this->engineController($engine)->index($this->request(['q' => 'anything']));

        $this->assertSame(['Bleach', 'One Piece', 'Naruto'], array_column($response->data()['items'], 'name'));
    }

    public function testIndexFallsBackToMysqlWhenTheEngineFails(): void
    {
        $this->create('One Piece');
        $this->create('Naruto');

        $engine = new ArraySearchEngine();
        $engine->failSearch = true;

        $response = $this->engineController($engine)->index($this->request(['q' => 'piece']));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['name']);
    }

    public function testShowReturnsTheAlternativeTitles(): void
    {
        $this->create('Shingeki no Kyojin', [], 1, [
            new MangaTitle('Attack on Titan', MangaTitle::TYPE_ENGLISH),
            new MangaTitle('AoT', MangaTitle::TYPE_ABBREVIATION),
        ]);

        $response = $this->controller->show('shingeki-no-kyojin');

        $this->assertCount(2, $response->data()['titles']);
        $this->assertSame('Attack on Titan', $response->data()['titles'][0]['title']);
        $this->assertSame(MangaTitle::TYPE_ABBREVIATION, $response->data()['titles'][1]['type']);
    }

    public function testIndexFiltersByCategorySlug(): void
    {
        $category = $this->categories->create('Ação');
        $this->create('One Piece', [$category->id]);
        $this->create('Naruto');

        $response = $this->controller->index($this->request(['category' => 'acao']));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('One Piece', $response->data()['items'][0]['name']);
    }

    public function testIndexFiltersByMultipleCategories(): void
    {
        $action = $this->categories->create('Ação');
        $adventure = $this->categories->create('Aventura');
        $this->create('One Piece', [$action->id]);
        $this->create('Naruto', [$adventure->id]);
        $this->create('Bleach', []);

        $response = $this->controller->index($this->request(['category' => ['acao', 'aventura']]));

        $this->assertCount(2, $response->data()['items']);
        $this->assertSame(['One Piece', 'Naruto'], array_column($response->data()['items'], 'name'));
    }

    public function testIndexReturnsEmptyWhenTheCategoryDoesNotExist(): void
    {
        $this->create('One Piece');

        $response = $this->controller->index($this->request(['category' => 'missing']));

        $this->assertCount(0, $response->data()['items']);
        $this->assertSame(0, $response->data()['meta']['total']);
    }

    public function testIndexFiltersByStatus(): void
    {
        $this->create('One Piece');
        $completed = $this->create('Naruto');
        $this->mangas->update($completed->id, 'Naruto', '/c.png', 'S', Manga::STATUS_COMPLETED, 1);

        $response = $this->controller->index($this->request(['status' => Manga::STATUS_COMPLETED]));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame('Naruto', $response->data()['items'][0]['name']);
    }

    public function testIndexReturnsEmptyWhenTheStatusIsUnknown(): void
    {
        $this->create('One Piece');

        $response = $this->controller->index($this->request(['status' => 'running']));

        $this->assertCount(0, $response->data()['items']);
        $this->assertSame(0, $response->data()['meta']['total']);
    }

    public function testIndexPaginates(): void
    {
        $this->create('One Piece');
        $this->create('Naruto');
        $this->create('Bleach');

        $response = $this->controller->index($this->request(['page' => '2', 'per_page' => '2']));

        $this->assertCount(1, $response->data()['items']);
        $this->assertSame(
            ['total' => 3, 'page' => 2, 'per_page' => 2, 'last_page' => 2],
            $response->data()['meta']
        );
    }

    public function testIndexClampsThePageSize(): void
    {
        $this->create('One Piece');

        $response = $this->controller->index($this->request(['per_page' => '5000']));

        $this->assertSame(100, $response->data()['meta']['per_page']);
    }

    public function testShowReturnsTheMangaWithItsAuthorAndCategories(): void
    {
        $authorId = $this->author('Eiichiro Oda');
        $category = $this->categories->create('Ação');
        $this->create('One Piece', [$category->id], $authorId);

        $response = $this->controller->show('one-piece');

        $data = $response->data();

        $this->assertSame('One Piece', $data['name']);
        $this->assertSame('Eiichiro Oda', $data['author']['name']);
        $this->assertCount(1, $data['categories']);
        $this->assertSame('Ação', $data['categories'][0]['name']);
    }

    public function testShowThrowsWhenTheMangaIsInactive(): void
    {
        $manga = $this->create('One Piece');
        $this->mangas->deactivate($manga->id);

        $this->expectException(NotFoundException::class);

        $this->controller->show('one-piece');
    }

    public function testShowThrowsWhenTheMangaDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->show('missing');
    }

    /**
     * @param array<string, string|list<string>> $query
     */
    private function request(array $query = []): Request
    {
        return new Request('GET', '/mangas', '127.0.0.1', [], [], [], $query);
    }

    /**
     * @param list<int> $categoryIds
     * @param list<MangaTitle> $titles
     */
    private function create(string $name, array $categoryIds = [], int $authorId = 1, array $titles = []): Manga
    {
        return $this->mangas->create(
            $name,
            '/uploads/covers/' . Manga::slugify($name) . '.png',
            'Synopsis of ' . $name,
            Manga::STATUS_IN_PROGRESS,
            $authorId,
            $categoryIds,
            $titles
        );
    }

    /**
     * Controller bound to the given search engine, for the search-backed cases.
     */
    private function engineController(ArraySearchEngine $engine): MangaController
    {
        return new MangaController($this->mangas, new AuthorRepository($this->pdo), $this->categories, $engine);
    }

    private function author(string $name): int
    {
        $statement = $this->pdo->prepare('INSERT INTO authors (name, slug) VALUES (:name, :slug)');
        $statement->execute(['name' => $name, 'slug' => strtolower(str_replace(' ', '-', $name))]);

        return (int) $this->pdo->lastInsertId();
    }
}
