<?php
namespace Tests\Controllers;

use App\Controllers\Admin\AdminUserController;
use App\Repositories\UserRepository;
use App\Requests\CreateUserRequest;
use App\Requests\UpdateUserRequest;
use Core\Exceptions\ConflictException;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\NotFoundException;
use Core\Http\Request;
use Core\Security\AuthenticatedUser;
use Core\Security\TokenVersionGuard;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeRedis;

final class AdminUserControllerTest extends TestCase
{
    private const SCHEMA = 'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        username TEXT NOT NULL UNIQUE,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL,
        banned_at TEXT NULL,
        token_version INTEGER NOT NULL DEFAULT 0
    )';

    private UserRepository $users;
    private AdminUserController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(self::SCHEMA);

        $this->users = new UserRepository($pdo);
        $this->controller = new AdminUserController(
            $this->users,
            new TokenVersionGuard(new FakeRedis(), $this->users)
        );

        $this->users->create('Ana Souza', 'ana_souza', 'ana@example.com', password_hash('secret123', PASSWORD_DEFAULT), 'user');
    }

    public function testIndexListsEveryUser(): void
    {
        $response = $this->controller->index($this->request(), $this->moderator());

        $this->assertSame(200, $response->status());
        $items = $response->data()['items'];
        $this->assertCount(1, $items);
        $this->assertSame('ana@example.com', $items[0]['email']);
        $this->assertArrayNotHasKey('password_hash', $items[0]);
        $this->assertSame(1, $response->data()['meta']['total']);
    }

    public function testStoreCreatesUserWithHashedPasswordAndAssignedRole(): void
    {
        $response = $this->controller->store($this->moderator(), $this->createRequest());

        $this->assertSame(201, $response->status());
        $this->assertSame('moderador', $response->data()['role']);

        $stored = $this->users->findByEmail('new@example.com');
        $this->assertNotNull($stored);
        $this->assertTrue(password_verify('secret123', $stored->passwordHash));
    }

    public function testStoreRejectsDuplicatedEmail(): void
    {
        $duplicate = $this->createRequest();
        $duplicate->email = 'ana@example.com';

        $this->expectException(ConflictException::class);

        $this->controller->store($this->moderator(), $duplicate);
    }

    public function testStoreRejectsDuplicatedUsername(): void
    {
        $duplicate = $this->createRequest();
        $duplicate->username = 'ana_souza';

        $this->expectException(ConflictException::class);

        $this->controller->store($this->moderator(), $duplicate);
    }

    public function testUpdateChangesFieldsAndKeepsPasswordWhenOmitted(): void
    {
        $before = $this->users->findById(1)->passwordHash;

        $request = new UpdateUserRequest();
        $request->name = 'Ana Maria';
        $request->role = 'admin';

        $response = $this->controller->update($this->admin(), $request, '1');

        $this->assertSame('Ana Maria', $response->data()['name']);
        $this->assertSame('admin', $response->data()['role']);
        $this->assertSame($before, $this->users->findById(1)->passwordHash);
    }

    public function testUpdateReplacesPasswordWhenProvided(): void
    {
        $request = new UpdateUserRequest();
        $request->password = 'new-secret-123';

        $this->controller->update($this->moderator(), $request, '1');

        $this->assertTrue(password_verify('new-secret-123', $this->users->findById(1)->passwordHash));
    }

    public function testUpdateRevokesTokensWhenTheRoleChanges(): void
    {
        $request = new UpdateUserRequest();
        $request->role = 'admin';

        $this->controller->update($this->admin(), $request, '1');

        $this->assertSame(1, $this->users->versionOf(1));
    }

    public function testUpdateKeepsTokensWhenRoleAndPasswordAreUnchanged(): void
    {
        $request = new UpdateUserRequest();
        $request->name = 'Ana Maria';

        $this->controller->update($this->moderator(), $request, '1');

        $this->assertSame(0, $this->users->versionOf(1));
    }

    public function testBanRevokesTokens(): void
    {
        $this->controller->ban($this->moderator(), '1');

        $this->assertSame(1, $this->users->versionOf(1));
    }

    public function testUpdateRejectsEmailUsedByAnotherUser(): void
    {
        $this->users->create('Bob', 'bob', 'bob@example.com', 'hashed', 'user');

        $request = new UpdateUserRequest();
        $request->email = 'bob@example.com';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->moderator(), $request, '1');
    }

    public function testUpdateThrowsWhenUserDoesNotExist(): void
    {
        $this->expectException(NotFoundException::class);

        $this->controller->update($this->moderator(), new UpdateUserRequest(), '999');
    }

    public function testUpdateRejectsModeratorManagingAnAdmin(): void
    {
        $this->users->create('Root', 'root', 'root@example.com', 'hashed', 'admin');

        $this->expectException(ForbiddenException::class);

        $this->controller->update($this->moderator(), new UpdateUserRequest(), '2');
    }

    public function testAdminMayManageAnotherAdmin(): void
    {
        $this->users->create('Root', 'root', 'root@example.com', 'hashed', 'admin');

        $response = $this->controller->update($this->admin(), new UpdateUserRequest(), '2');

        $this->assertSame(200, $response->status());
    }

    public function testBanRejectsModeratorBanningAnAdmin(): void
    {
        $this->users->create('Root', 'root', 'root@example.com', 'hashed', 'admin');

        $this->expectException(ForbiddenException::class);

        $this->controller->ban($this->moderator(), '2');
    }

    public function testUnbanRejectsModeratorUnbanningAnAdmin(): void
    {
        $this->users->create('Root', 'root', 'root@example.com', 'hashed', 'admin');

        $this->expectException(ForbiddenException::class);

        $this->controller->unban($this->moderator(), '2');
    }

    public function testStoreRejectsAdminRoleFromModerator(): void
    {
        $request = $this->createRequest();
        $request->role = 'admin';

        $this->expectException(ForbiddenException::class);

        $this->controller->store($this->moderator(), $request);
    }

    public function testStoreAllowsAdminRoleFromAdmin(): void
    {
        $request = $this->createRequest();
        $request->role = 'admin';

        $response = $this->controller->store($this->admin(), $request);

        $this->assertSame(201, $response->status());
        $this->assertSame('admin', $response->data()['role']);
    }

    public function testUpdateRejectsAdminRoleFromModerator(): void
    {
        $request = new UpdateUserRequest();
        $request->role = 'admin';

        $this->expectException(ForbiddenException::class);

        $this->controller->update($this->moderator(), $request, '1');
    }

    public function testBanMarksTheUserAsBanned(): void
    {
        $response = $this->controller->ban($this->moderator(), '1');

        $this->assertNotNull($response->data()['banned_at']);
        $this->assertTrue($this->users->findById(1)->isBanned());
    }

    public function testBanRejectsOwnAccount(): void
    {
        $this->expectException(ForbiddenException::class);

        $this->controller->ban($this->moderator(1), '1');
    }

    public function testUnbanClearsTheBan(): void
    {
        $this->controller->ban($this->moderator(), '1');

        $response = $this->controller->unban($this->moderator(), '1');

        $this->assertNull($response->data()['banned_at']);
        $this->assertFalse($this->users->findById(1)->isBanned());
    }

    public function testDestroyRemovesTheUser(): void
    {
        $response = $this->controller->destroy($this->admin(), '1');

        $this->assertSame(200, $response->status());
        $this->assertNull($this->users->findById(1));
    }

    public function testDestroyRejectsOwnAccount(): void
    {
        $this->expectException(ForbiddenException::class);

        $this->controller->destroy($this->admin(1), '1');
    }

    private function createRequest(): CreateUserRequest
    {
        $request = new CreateUserRequest();
        $request->name = 'New User';
        $request->username = 'new_user';
        $request->email = 'new@example.com';
        $request->password = 'secret123';
        $request->role = 'moderador';

        return $request;
    }

    private function moderator(int $id = 9): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'mod@example.com', 'moderador');
    }

    private function request(array $query = []): Request
    {
        return new Request('GET', '/admin/users', '127.0.0.1', [], [], [], $query);
    }

    private function admin(int $id = 8): AuthenticatedUser
    {
        return new AuthenticatedUser($id, 'admin@example.com', 'admin');
    }
}
