<?php
namespace Tests\Controllers;

use App\Controllers\Auth\AuthController;
use App\Repositories\UserRepository;
use App\Requests\LoginRequest;
use App\Requests\RegisterRequest;
use Core\Exceptions\ConflictException;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\UnauthorizedException;
use Core\Security\AuthenticatedUser;
use Core\Security\Jwt;
use Core\Security\TokenBlacklist;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakeRedis;

final class AuthControllerTest extends TestCase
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

    private AuthController $controller;
    private UserRepository $users;

    /** HS256 requires a key of at least 32 bytes. */
    private const SECRET = 'test-secret-key-with-at-least-32-bytes!!';

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(self::SCHEMA);

        $this->users = new UserRepository($pdo);
        $this->controller = new AuthController($this->users, new Jwt(self::SECRET));
    }

    public function testRegisterStoresHashedPasswordAndReturnsToken(): void
    {
        $response = $this->controller->register($this->registerRequest());

        $this->assertSame(201, $response->status());

        $data = $response->data();
        $this->assertSame('ana@example.com', $data['user']['email']);
        $this->assertSame('user', $data['user']['role']);
        $this->assertArrayNotHasKey('password', $data['user']);

        $claims = (new Jwt(self::SECRET))->decode($data['token']);
        $this->assertSame('1', $claims['sub']);
        $this->assertSame('ana@example.com', $claims['email']);
        $this->assertSame('user', $claims['role']);
        $this->assertSame(0, $claims['ver']);

        $stored = $this->users->findByEmail('ana@example.com');
        $this->assertNotNull($stored);
        $this->assertNotSame('secret123', $stored->passwordHash);
        $this->assertTrue(password_verify('secret123', $stored->passwordHash));
    }

    public function testRegisterRejectsDuplicatedEmail(): void
    {
        $this->controller->register($this->registerRequest());

        $duplicate = $this->registerRequest();
        $duplicate->username = 'other_user';

        $this->expectException(ConflictException::class);

        $this->controller->register($duplicate);
    }

    public function testRegisterRejectsDuplicatedUsername(): void
    {
        $this->controller->register($this->registerRequest());

        $duplicate = $this->registerRequest();
        $duplicate->email = 'other@example.com';

        $this->expectException(ConflictException::class);

        $this->controller->register($duplicate);
    }

    public function testLoginReturnsTokenForValidCredentials(): void
    {
        $this->controller->register($this->registerRequest());

        $response = $this->controller->login($this->loginRequest());

        $this->assertSame(200, $response->status());
        $this->assertSame('ana@example.com', $response->data()['user']['email']);
        $this->assertNotEmpty($response->data()['token']);
    }

    public function testLoginAcceptsUsernameInsteadOfEmail(): void
    {
        $this->controller->register($this->registerRequest());

        $request = $this->loginRequest();
        $request->identifier = 'ana_souza';

        $response = $this->controller->login($request);

        $this->assertSame(200, $response->status());
        $this->assertSame('ana@example.com', $response->data()['user']['email']);
    }

    public function testLoginRejectsUnknownIdentifier(): void
    {
        $this->expectException(UnauthorizedException::class);

        $this->controller->login($this->loginRequest());
    }

    public function testLoginRejectsWrongPassword(): void
    {
        $this->controller->register($this->registerRequest());

        $request = $this->loginRequest();
        $request->password = 'wrong-password';

        $this->expectException(UnauthorizedException::class);

        $this->controller->login($request);
    }

    public function testLoginRejectsBannedUser(): void
    {
        $this->controller->register($this->registerRequest());
        $stored = $this->users->findByEmail('ana@example.com');
        $this->users->ban($stored->id, date('Y-m-d H:i:s'));

        $this->expectException(ForbiddenException::class);

        $this->controller->login($this->loginRequest());
    }

    public function testMeReturnsTheAuthenticatedIdentity(): void
    {
        $response = $this->controller->me(new AuthenticatedUser(1, 'ana@example.com', 'user', 'token-id', time() + 60));

        $this->assertSame(200, $response->status());
        $this->assertSame(['id' => 1, 'email' => 'ana@example.com', 'role' => 'user'], $response->data());
    }

    public function testLogoutRevokesThePresentedToken(): void
    {
        $redis = new FakeRedis();
        $controller = new AuthController($this->users, new Jwt(self::SECRET), new TokenBlacklist($redis));

        $response = $controller->logout(new AuthenticatedUser(1, 'ana@example.com', 'user', 'token-id', time() + 60));

        $this->assertSame(200, $response->status());
        $this->assertArrayHasKey('revoked-token:token-id', $redis->store);
    }

    private function registerRequest(): RegisterRequest
    {
        $request = new RegisterRequest();
        $request->name = 'Ana Souza';
        $request->username = 'ana_souza';
        $request->email = 'ana@example.com';
        $request->password = 'secret123';

        return $request;
    }

    private function loginRequest(): LoginRequest
    {
        $request = new LoginRequest();
        $request->identifier = 'ana@example.com';
        $request->password = 'secret123';

        return $request;
    }
}
