<?php
namespace Tests\Controllers;

use App\Controllers\Catalog\TypeController;
use App\Repositories\TypeRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class CatalogTypeControllerTest extends TestCase
{
    private TypeRepository $types;
    private TypeController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE types (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->types = new TypeRepository($pdo);
        $this->controller = new TypeController($this->types);
    }

    public function testIndexListsActiveTypes(): void
    {
        $this->types->create('Mangá');
        $hidden = $this->types->create('Webtoon');
        $this->types->deactivate($hidden->id);

        $response = $this->controller->index();

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data());
        $this->assertSame('manga', $response->data()[0]['slug']);
    }

    public function testIndexReturnsAnEmptyListWhenThereIsNoActiveType(): void
    {
        $type = $this->types->create('Mangá');
        $this->types->deactivate($type->id);

        $this->assertSame([], $this->controller->index()->data());
    }
}
