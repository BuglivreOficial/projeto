<?php
namespace Tests\Controllers;

use App\Controllers\Catalog\CategoryController;
use App\Repositories\CategoryRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class CatalogCategoryControllerTest extends TestCase
{
    private CategoryRepository $categories;
    private CategoryController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE categories (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->categories = new CategoryRepository($pdo);
        $this->controller = new CategoryController($this->categories);
    }

    public function testIndexListsActiveCategories(): void
    {
        $this->categories->create('Ação');
        $hidden = $this->categories->create('Romance');
        $this->categories->deactivate($hidden->id);

        $response = $this->controller->index();

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data());
        $this->assertSame('acao', $response->data()[0]['slug']);
    }

    public function testIndexReturnsAnEmptyListWhenThereIsNoActiveCategory(): void
    {
        $category = $this->categories->create('Ação');
        $this->categories->deactivate($category->id);

        $this->assertSame([], $this->controller->index()->data());
    }
}
