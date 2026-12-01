<?php
namespace Tests\Controllers;

use App\Controllers\Auth\EmailVerificationController;
use App\Repositories\EmailVerificationRepository;
use App\Repositories\UserRepository;
use App\Requests\VerifyEmailRequest;
use App\Services\EmailVerifier;
use Core\Exceptions\ValidationException;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayMailer;

final class EmailVerificationControllerTest extends TestCase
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
    ];

    private UserRepository $users;
    private EmailVerificationRepository $tokens;
    private ArrayMailer $mailer;
    private EmailVerificationController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::SCHEMA as $statement) {
            $pdo->exec($statement);
        }

        $this->users = new UserRepository($pdo);
        $this->tokens = new EmailVerificationRepository($pdo);
        $this->mailer = new ArrayMailer();
        $this->controller = new EmailVerificationController(
            $this->users,
            $this->tokens,
            new EmailVerifier($this->tokens, $this->mailer)
        );

        $this->users->create('Ana Souza', 'ana', 'ana@example.com', password_hash('secret123', PASSWORD_DEFAULT), 'user');
    }

    public function testVerifyConfirmsTheEmailAndConsumesTheToken(): void
    {
        $this->tokens->create(1, hash('sha256', 'good-token'), date('Y-m-d H:i:s', time() + 60));

        $response = $this->controller->verify($this->request('good-token'));

        $this->assertSame(200, $response->status());
        $this->assertNotNull($response->data()['email_verified_at']);
        $this->assertTrue($this->users->findById(1)->isEmailVerified());
        $this->assertNull($this->tokens->userIdForValidToken(hash('sha256', 'good-token')));
    }

    public function testVerifyRejectsUnknownToken(): void
    {
        $this->expectException(ValidationException::class);

        $this->controller->verify($this->request('missing-token'));
    }

    public function testVerifyRejectsExpiredToken(): void
    {
        $this->tokens->create(1, hash('sha256', 'old-token'), date('Y-m-d H:i:s', time() - 10));

        $this->expectException(ValidationException::class);

        $this->controller->verify($this->request('old-token'));
    }

    public function testResendSendsANewTokenWhenUnverified(): void
    {
        $response = $this->controller->resend(new AuthenticatedUser(1, 'ana@example.com', 'user'));

        $this->assertSame(200, $response->status());
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame('ana@example.com', $this->mailer->sent[0]['to']);
    }

    public function testResendIsSilentWhenAlreadyVerified(): void
    {
        $this->users->markEmailVerified(1, date('Y-m-d H:i:s'));

        $response = $this->controller->resend(new AuthenticatedUser(1, 'ana@example.com', 'user'));

        $this->assertSame(200, $response->status());
        $this->assertCount(0, $this->mailer->sent);
    }

    private function request(string $token): VerifyEmailRequest
    {
        $request = new VerifyEmailRequest();
        $request->token = $token;

        return $request;
    }
}
