<?php
namespace Tests\Controllers;

use App\Controllers\Admin\AdminTypeController;
use App\Repositories\TypeRepository;
use App\Requests\CreateTypeRequest;
use App\Requests\UpdateTypeRequest;
use Core\Exceptions\ConflictException;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;

final class AdminTypeControllerTest extends TestCase
{
    private const SCHEMA = 'CREATE TABLE types (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        slug TEXT NOT NULL UNIQUE,
        is_active INTEGER NOT NULL DEFAULT 1
    )';

    private TypeRepository $types;
    private AdminTypeController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(self::SCHEMA);

        $this->types = new TypeRepository($pdo);
        $this->controller = new AdminTypeController($this->types);
    }

    public function testIndexListsEveryType(): void
    {
        $this->types->create('Mangá');

        $response = $this->controller->index($this->request(), $this->moderator());

        $this->assertSame(200, $response->status());
        $items = $response->data()['items'];
        $this->assertCount(1, $items);
        $this->assertSame('manga', $items[0]['slug']);
    }

    public function testStoreCreatesTypeWithGeneratedSlug(): void
    {
        $response = $this->controller->store($this->moderator(), $this->createRequest());

        $this->assertSame(201, $response->status());
        $this->assertSame('Mangá', $response->data()['name']);
        $this->assertSame('manga', $response->data()['slug']);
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

        $request = new CreateTypeRequest();
        $request->name = 'MANGA';

        $this->expectException(ConflictException::class);

        $this->controller->store($this->moderator(), $request);
    }

    public function testUpdateChangesNameAndRegeneratesSlug(): void
    {
        $type = $this->types->create('Mangá');

        $request = new UpdateTypeRequest();
        $request->name = 'Webtoon';

        $response = $this->controller->update($this->moderator(), $request, (string) $type->id);

        $this->assertSame('Webtoon', $response->data()['name']);
        $this->assertSame('webtoon', $response->data()['slug']);
    }

    public function testUpdateWithoutNameKeepsTheCurrentName(): void
    {
        $type = $this->types->create('Mangá');

        $response = $this->controller->update($this->moderator(), new UpdateTypeRequest(), (string) $type->id);

        $this->assertSame('Mangá', $response->data()['name']);
        $this->assertSame('manga', $response->data()['slug']);
    }

    public function testUpdateRejectsNameUsedByAnotherType(): void
    {
        $first = $this->types->create('Mangá');
        $this->types->create('Webtoon');

        $request = new UpdateTypeRequest();
        $request->name = 'Webtoon';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->moderator(), $request, (string) $first->id);
    }

    public function testUpdateKeepsItsOwnName(): void
    {
        $type = $this->types->create('Mangá');

        $request = new UpdateTypeRequest();
        $request->name = 'Mangá';

        $response = $this->controller->update($this->moderator(), $request, (string) $type->id);

        $this->assertSame('Mangá', $response->data()['name']);
        $this->assertSame('manga', $response->data()['slug']);
    }

    public function testUpdateThrowsWhenTypeDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->update($this->moderator(), new UpdateTypeRequest(), '999');
    }

    public function testDeactivateMarksTypeAsInactive(): void
    {
        $type = $this->types->create('Mangá');

        $response = $this->controller->deactivate($this->moderator(), (string) $type->id);

        $this->assertFalse($response->data()['active']);
        $this->assertFalse($this->types->findById($type->id)->isActive());
    }

    public function testActivateMarksTypeAsActive(): void
    {
        $type = $this->types->create('Mangá');
        $this->types->deactivate($type->id);

        $response = $this->controller->activate($this->moderator(), (string) $type->id);

        $this->assertTrue($response->data()['active']);
    }

    public function testActivateThrowsWhenTypeDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->activate($this->moderator(), '999');
    }

    public function testDestroyRemovesTheType(): void
    {
        $type = $this->types->create('Mangá');

        $response = $this->controller->destroy($this->admin(), (string) $type->id);

        $this->assertSame(200, $response->status());
        $this->assertNull($this->types->findById($type->id));
    }

    public function testDestroyThrowsWhenTypeDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->destroy($this->admin(), '999');
    }

    private function createRequest(): CreateTypeRequest
    {
        $request = new CreateTypeRequest();
        $request->name = 'Mangá';

        return $request;
    }

    private function moderator(int $id = 9): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'mod@example.com', 'moderador');
    }

    private function request(array $query = []): Request
    {
        return new Request('GET', '/admin/types', '127.0.0.1', [], [], [], $query);
    }

    private function admin(int $id = 8): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'admin@example.com', 'admin');
    }
}
