<?php
namespace Tests\Controllers;

use App\Controllers\Admin\AdminCategoryController;
use App\Repositories\CategoryRepository;
use App\Requests\CreateCategoryRequest;
use App\Requests\UpdateCategoryRequest;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class AdminCategoryControllerTest extends TestCase
{
    private const SCHEMA = 'CREATE TABLE categories (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        is_active INTEGER NOT NULL DEFAULT 1
    )';

    private CategoryRepository $categories;
    private AdminCategoryController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(self::SCHEMA);

        $this->categories = new CategoryRepository($pdo);
        $this->controller = new AdminCategoryController($this->categories);
    }

    public function testIndexListsEveryCategory(): void
    {
        $this->categories->create('Ação', 'acao');

        $response = $this->controller->index($this->moderator());

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $response->data());
        $this->assertSame('acao', $response->data()[0]['slug']);
    }

    public function testStoreCreatesCategory(): void
    {
        $response = $this->controller->store($this->moderator(), $this->createRequest());

        $this->assertSame(201, $response->status());
        $this->assertSame('acao', $response->data()['slug']);
        $this->assertTrue($response->data()['active']);
        $this->assertNotNull($this->categories->findBySlug('acao'));
    }

    public function testStoreRejectsDuplicatedSlug(): void
    {
        $this->categories->create('Ação', 'acao');

        $this->expectException(ConflictException::class);

        $this->controller->store($this->moderator(), $this->createRequest());
    }

    public function testUpdateChangesFields(): void
    {
        $category = $this->categories->create('Ação', 'acao');

        $request = new UpdateCategoryRequest();
        $request->name = 'Aventura';
        $request->slug = 'aventura';

        $response = $this->controller->update($this->moderator(), $request, (string) $category->id);

        $this->assertSame('Aventura', $response->data()['name']);
        $this->assertSame('aventura', $response->data()['slug']);
    }

    public function testUpdateKeepsFieldsWhenOmitted(): void
    {
        $category = $this->categories->create('Ação', 'acao');

        $request = new UpdateCategoryRequest();
        $request->name = 'Aventura';

        $response = $this->controller->update($this->moderator(), $request, (string) $category->id);

        $this->assertSame('Aventura', $response->data()['name']);
        $this->assertSame('acao', $response->data()['slug']);
    }

    public function testUpdateRejectsSlugUsedByAnotherCategory(): void
    {
        $first = $this->categories->create('Ação', 'acao');
        $this->categories->create('Romance', 'romance');

        $request = new UpdateCategoryRequest();
        $request->slug = 'romance';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->moderator(), $request, (string) $first->id);
    }

    public function testUpdateThrowsWhenCategoryDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->update($this->moderator(), new UpdateCategoryRequest(), '999');
    }

    public function testDeactivateMarksCategoryAsInactive(): void
    {
        $category = $this->categories->create('Ação', 'acao');

        $response = $this->controller->deactivate($this->moderator(), (string) $category->id);

        $this->assertFalse($response->data()['active']);
        $this->assertFalse($this->categories->findById($category->id)->isActive());
    }

    public function testActivateMarksCategoryAsActive(): void
    {
        $category = $this->categories->create('Ação', 'acao');
        $this->categories->deactivate($category->id);

        $response = $this->controller->activate($this->moderator(), (string) $category->id);

        $this->assertTrue($response->data()['active']);
    }

    public function testActivateThrowsWhenCategoryDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->activate($this->moderator(), '999');
    }

    public function testDestroyRemovesTheCategory(): void
    {
        $category = $this->categories->create('Ação', 'acao');

        $response = $this->controller->destroy($this->admin(), (string) $category->id);

        $this->assertSame(200, $response->status());
        $this->assertNull($this->categories->findById($category->id));
    }

    public function testDestroyThrowsWhenCategoryDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->destroy($this->admin(), '999');
    }

    private function createRequest(): CreateCategoryRequest
    {
        $request = new CreateCategoryRequest();
        $request->name = 'Ação';
        $request->slug = 'acao';

        return $request;
    }

    private function moderator(int $id = 9): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'mod@example.com', 'moderador');
    }

    private function admin(int $id = 8): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'admin@example.com', 'admin');
    }
}
