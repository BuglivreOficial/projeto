<?php
namespace Tests\Controllers;

use App\Controllers\Catalog\AuthorController;
use App\Repositories\AuthorRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class CatalogAuthorControllerTest extends TestCase
{
    private AuthorRepository $authors;
    private AuthorController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE authors (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                slug TEXT NOT NULL UNIQUE,
                is_active INTEGER NOT NULL DEFAULT 1
            )'
        );

        $this->authors = new AuthorRepository($pdo);
        $this->controller = new AuthorController($this->authors);
    }

    public function testIndexListsActiveAuthors(): void
    {
        $this->authors->create('Eiichiro Oda');
        $hidden = $this->authors->create('Masashi Kishimoto');
        $this->authors->deactivate($hidden->id);

        $response = $this->controller->index();

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data());
        $this->assertSame('eiichiro-oda', $response->data()[0]['slug']);
    }

    public function testIndexReturnsAnEmptyListWhenThereIsNoActiveAuthor(): void
    {
        $author = $this->authors->create('Eiichiro Oda');
        $this->authors->deactivate($author->id);

        $this->assertSame([], $this->controller->index()->data());
    }
}
