<?php
namespace Tests\Controllers;

use App\Controllers\Auth\PasswordResetController;
use App\Repositories\PasswordResetRepository;
use App\Repositories\UserRepository;
use App\Requests\ForgotPasswordRequest;
use App\Requests\ResetPasswordRequest;
use Core\Exceptions\ValidationException;
use Core\Security\TokenVersionGuard;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayMailer;
use Tests\Support\FakeRedis;

final class PasswordResetControllerTest extends TestCase
{
    private const USERS_SCHEMA = 'CREATE TABLE users (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        name TEXT NOT NULL,
        username TEXT NOT NULL UNIQUE,
        email TEXT NOT NULL UNIQUE,
        password_hash TEXT NOT NULL,
        role TEXT NOT NULL,
        banned_at TEXT NULL,
        token_version INTEGER NOT NULL DEFAULT 0
    )';

    private const RESETS_SCHEMA = 'CREATE TABLE password_resets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL,
        token_hash TEXT NOT NULL UNIQUE,
        expires_at TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )';

    private UserRepository $users;
    private PasswordResetRepository $resets;
    private ArrayMailer $mailer;
    private PasswordResetController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(self::USERS_SCHEMA);
        $pdo->exec(self::RESETS_SCHEMA);

        $this->users = new UserRepository($pdo);
        $this->resets = new PasswordResetRepository($pdo);
        $this->mailer = new ArrayMailer();
        $this->controller = new PasswordResetController(
            $this->users,
            $this->resets,
            $this->mailer,
            new TokenVersionGuard(new FakeRedis(), $this->users)
        );

        $this->users->create(
            'Ana Souza',
            'ana_souza',
            'ana@example.com',
            password_hash('secret123', PASSWORD_DEFAULT),
            'user'
        );
    }

    public function testForgotSendsAnEmailForKnownUser(): void
    {
        $response = $this->controller->forgot($this->forgotRequest('ana@example.com'));

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame('ana@example.com', $this->mailer->sent[0]['to']);

        $token = $this->tokenFrom($this->mailer->sent[0]['html']);
        $this->assertSame('ana@example.com', $this->resets->emailForValidToken(hash('sha256', $token)));
    }

    public function testForgotIsSilentForUnknownUser(): void
    {
        $response = $this->controller->forgot($this->forgotRequest('ghost@example.com'));

        $this->assertSame(200, $response->status());
        $this->assertCount(0, $this->mailer->sent);
    }

    public function testResetChangesThePasswordAndConsumesTheToken(): void
    {
        $this->controller->forgot($this->forgotRequest('ana@example.com'));
        $token = $this->tokenFrom($this->mailer->sent[0]['html']);

        $response = $this->controller->reset($this->resetRequest($token, 'new-secret-123'));

        $this->assertSame(200, $response->status());

        $user = $this->users->findByEmail('ana@example.com');
        $this->assertTrue(password_verify('new-secret-123', $user->passwordHash));
        $this->assertNull($this->resets->emailForValidToken(hash('sha256', $token)));
    }

    public function testResetRevokesPreviouslyIssuedTokens(): void
    {
        $this->controller->forgot($this->forgotRequest('ana@example.com'));
        $token = $this->tokenFrom($this->mailer->sent[0]['html']);

        $this->controller->reset($this->resetRequest($token, 'new-secret-123'));

        $this->assertSame(1, $this->users->versionOf(1));
    }

    public function testResetRejectsUnknownToken(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->reset($this->resetRequest('unknown-token', 'new-secret-123'));
    }

    public function testResetRejectsExpiredToken(): void
    {
        $this->resets->create('ana@example.com', hash('sha256', 'expired'), date('Y-m-d H:i:s', time() - 10));

        $this->expectException(ValidationException::class);

        $this->controller->reset($this->resetRequest('expired', 'new-secret-123'));
    }

    private function forgotRequest(string $email): ForgotPasswordRequest
    {
        $request = new ForgotPasswordRequest();
        $request->email = $email;

        return $request;
    }

    private function resetRequest(string $token, string $password): ResetPasswordRequest
    {
        $request = new ResetPasswordRequest();
        $request->token = $token;
        $request->password = $password;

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
