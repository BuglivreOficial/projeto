<?php
namespace Tests\Controllers;

use App\Controllers\Admin\AdminAuthorController;
use App\Repositories\AuthorRepository;
use App\Requests\CreateAuthorRequest;
use App\Requests\UpdateAuthorRequest;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class AdminAuthorControllerTest extends TestCase
{
    private const SCHEMA = 'CREATE TABLE authors (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        is_active INTEGER NOT NULL DEFAULT 1
    )';

    private AuthorRepository $authors;
    private AdminAuthorController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(self::SCHEMA);

        $this->authors = new AuthorRepository($pdo);
        $this->controller = new AdminAuthorController($this->authors);
    }

    public function testIndexListsEveryAuthor(): void
    {
        $this->authors->create('Eiichiro Oda');

        $response = $this->controller->index($this->request(), $this->moderator());

        $this->assertSame(200, $response->status());
        $items = $response->data()['items'];
        $this->assertCount(1, $items);
        $this->assertSame('eiichiro-oda', $items[0]['slug']);
    }

    public function testStoreCreatesAuthorWithGeneratedSlug(): void
    {
        $response = $this->controller->store($this->moderator(), $this->createRequest());

        $this->assertSame(201, $response->status());
        $this->assertSame('Eiichiro Oda', $response->data()['name']);
        $this->assertSame('eiichiro-oda', $response->data()['slug']);
        $this->assertTrue($response->data()['active']);
    }

    public function testStoreRejectsDuplicatedName(): void
    {
        $this->controller->store($this->moderator(), $this->createRequest());

        $this->expectException(ConflictException::class);

        $this->controller->store($this->moderator(), $this->createRequest());
    }

    public function testStoreRejectsNameDifferingOnlyByCase(): void
    {
        $this->controller->store($this->moderator(), $this->createRequest());

        $request = new CreateAuthorRequest();
        $request->name = 'EIICHIRO ODA';

        $this->expectException(ConflictException::class);

        $this->controller->store($this->moderator(), $request);
    }

    public function testUpdateChangesNameAndRegeneratesSlug(): void
    {
        $author = $this->authors->create('Eiichiro Oda');

        $request = new UpdateAuthorRequest();
        $request->name = 'Masashi Kishimoto';

        $response = $this->controller->update($this->moderator(), $request, (string) $author->id);

        $this->assertSame('Masashi Kishimoto', $response->data()['name']);
        $this->assertSame('masashi-kishimoto', $response->data()['slug']);
    }

    public function testUpdateWithoutNameKeepsTheCurrentName(): void
    {
        $author = $this->authors->create('Eiichiro Oda');

        $response = $this->controller->update($this->moderator(), new UpdateAuthorRequest(), (string) $author->id);

        $this->assertSame('Eiichiro Oda', $response->data()['name']);
        $this->assertSame('eiichiro-oda', $response->data()['slug']);
    }

    public function testUpdateRejectsNameUsedByAnotherAuthor(): void
    {
        $first = $this->authors->create('Eiichiro Oda');
        $this->authors->create('Masashi Kishimoto');

        $request = new UpdateAuthorRequest();
        $request->name = 'Masashi Kishimoto';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->moderator(), $request, (string) $first->id);
    }

    public function testUpdateKeepsItsOwnName(): void
    {
        $author = $this->authors->create('Eiichiro Oda');

        $request = new UpdateAuthorRequest();
        $request->name = 'Eiichiro Oda';

        $response = $this->controller->update($this->moderator(), $request, (string) $author->id);

        $this->assertSame('Eiichiro Oda', $response->data()['name']);
        $this->assertSame('eiichiro-oda', $response->data()['slug']);
    }

    public function testUpdateThrowsWhenAuthorDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->update($this->moderator(), new UpdateAuthorRequest(), '999');
    }

    public function testDeactivateMarksAuthorAsInactive(): void
    {
        $author = $this->authors->create('Eiichiro Oda');

        $response = $this->controller->deactivate($this->moderator(), (string) $author->id);

        $this->assertFalse($response->data()['active']);
        $this->assertFalse($this->authors->findById($author->id)->isActive());
    }

    public function testActivateMarksAuthorAsActive(): void
    {
        $author = $this->authors->create('Eiichiro Oda');
        $this->authors->deactivate($author->id);

        $response = $this->controller->activate($this->moderator(), (string) $author->id);

        $this->assertTrue($response->data()['active']);
    }

    public function testActivateThrowsWhenAuthorDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->activate($this->moderator(), '999');
    }

    public function testDestroyRemovesTheAuthor(): void
    {
        $author = $this->authors->create('Eiichiro Oda');

        $response = $this->controller->destroy($this->admin(), (string) $author->id);

        $this->assertSame(200, $response->status());
        $this->assertNull($this->authors->findById($author->id));
    }

    public function testDestroyThrowsWhenAuthorDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->destroy($this->admin(), '999');
    }

    private function createRequest(): CreateAuthorRequest
    {
        $request = new CreateAuthorRequest();
        $request->name = 'Eiichiro Oda';

        return $request;
    }

    private function moderator(int $id = 9): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'mod@example.com', 'moderador');
    }

    private function request(array $query = []): Request
    {
        return new Request('GET', '/admin/authors', '127.0.0.1', [], [], [], $query);
    }

    private function admin(int $id = 8): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'admin@example.com', 'admin');
    }
}
