<?php
namespace Tests\Controllers;

use App\Controllers\Auth\AuthController;
use App\Repositories\EmailVerificationRepository;
use App\Repositories\RefreshTokenRepository;
use App\Repositories\UserRepository;
use App\Requests\LoginRequest;
use App\Requests\RefreshTokenRequest;
use App\Requests\RegisterRequest;
use App\Services\EmailVerifier;
use Core\Exceptions\ConflictException;
use Core\Exceptions\ForbiddenException;
use Core\Exceptions\UnauthorizedException;
use Core\Security\AuthenticatedUser;
use Core\Security\Jwt;
use Core\Security\TokenBlacklist;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayMailer;
use Tests\Support\FakeRedis;

final class AuthControllerTest extends TestCase
{
    private const SCHEMA = [
        'CREATE TABLE users (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            name TEXT NOT NULL,
            username TEXT NOT NULL UNIQUE,
            email TEXT NOT NULL UNIQUE,
            password_hash TEXT NOT NULL,
            role TEXT NOT NULL,
            banned_at TEXT NULL,
            token_version INTEGER NOT NULL DEFAULT 0,
            email_verified_at TEXT NULL
        )',
        'CREATE TABLE email_verifications (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )',
        'CREATE TABLE refresh_tokens (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            user_id INTEGER NOT NULL,
            token_hash TEXT NOT NULL UNIQUE,
            expires_at TEXT NOT NULL,
            created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
        )',
    ];

    /** HS256 requires a key of at least 32 bytes. */
    private const SECRET = 'test-secret-key-with-at-least-32-bytes!!';

    private PDO $pdo;
    private UserRepository $users;
    private RefreshTokenRepository $refreshTokens;
    private EmailVerificationRepository $verifications;
    private ArrayMailer $mailer;
    private AuthController $controller;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::SCHEMA as $statement) {
            $this->pdo->exec($statement);
        }

        $this->users = new UserRepository($this->pdo);
        $this->refreshTokens = new RefreshTokenRepository($this->pdo);
        $this->verifications = new EmailVerificationRepository($this->pdo);
        $this->mailer = new ArrayMailer();
        $this->controller = $this->controller();
    }

    public function testRegisterStoresHashedPasswordAndReturnsTokens(): void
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

        $this->assertNotEmpty($data['refresh_token']);
        $this->assertNotNull($this->refreshTokens->userIdForValidToken(hash('sha256', $data['refresh_token'])));

        $stored = $this->users->findByEmail('ana@example.com');
        $this->assertNotNull($stored);
        $this->assertNotSame('secret123', $stored->passwordHash);
        $this->assertTrue(password_verify('secret123', $stored->passwordHash));
    }

    public function testRegisterSendsAVerificationEmail(): void
    {
        $this->controller->register($this->registerRequest());

        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame('ana@example.com', $this->mailer->sent[0]['to']);

        $token = $this->tokenFrom($this->mailer->sent[0]['html']);
        $this->assertSame(1, $this->verifications->userIdForValidToken(hash('sha256', $token)));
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
        $this->assertNotEmpty($response->data()['refresh_token']);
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

    public function testRefreshRotatesTheToken(): void
    {
        $issued = $this->controller->register($this->registerRequest())->data()['refresh_token'];

        $response = $this->controller->refresh($this->refreshRequest($issued));

        $this->assertSame(200, $response->status());
        $this->assertNotEmpty($response->data()['token']);

        $rotated = $response->data()['refresh_token'];
        $this->assertNotSame($issued, $rotated);

        // The presented token is single use: it no longer resolves...
        $this->assertNull($this->refreshTokens->userIdForValidToken(hash('sha256', $issued)));
        // ...while the rotated one does.
        $this->assertSame(1, $this->refreshTokens->userIdForValidToken(hash('sha256', $rotated)));
    }

    public function testRefreshRejectsUnknownToken(): void
    {
        $this->expectException(UnauthorizedException::class);

        $this->controller->refresh($this->refreshRequest('unknown-token'));
    }

    public function testRefreshRejectsBannedUser(): void
    {
        $issued = $this->controller->register($this->registerRequest())->data()['refresh_token'];
        $this->users->ban(1, date('Y-m-d H:i:s'));

        $this->expectException(ForbiddenException::class);

        $this->controller->refresh($this->refreshRequest($issued));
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
        $controller = $this->controller(new TokenBlacklist($redis));

        $response = $controller->logout(new AuthenticatedUser(1, 'ana@example.com', 'user', 'token-id', time() + 60));

        $this->assertSame(200, $response->status());
        $this->assertArrayHasKey('revoked-token:token-id', $redis->store);
    }

    public function testLogoutDropsTheRefreshTokens(): void
    {
        $issued = $this->controller->register($this->registerRequest())->data()['refresh_token'];

        $controller = $this->controller(new TokenBlacklist(new FakeRedis()));
        $controller->logout(new AuthenticatedUser(1, 'ana@example.com', 'user', 'token-id', time() + 60));

        $this->assertNull($this->refreshTokens->userIdForValidToken(hash('sha256', $issued)));
    }

    /**
     * Build the controller over the shared SQLite connection, optionally with a blacklist.
     */
    private function controller(?TokenBlacklist $blacklist = null): AuthController
    {
        return new AuthController(
            $this->users,
            new Jwt(self::SECRET),
            $blacklist,
            $this->refreshTokens,
            new EmailVerifier($this->verifications, $this->mailer)
        );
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

    private function refreshRequest(string $token): RefreshTokenRequest
    {
        $request = new RefreshTokenRequest();
        $request->refresh_token = $token;

        return $request;
    }

    /**
     * Extract the plain token embedded in the email body.
     */
    private function tokenFrom(string $html): string
    {
        preg_match('#<strong>([^<]+)</strong>#', $html, $matches);

        return $matches[1];
    }
}
