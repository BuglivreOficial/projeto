<?php
namespace Tests\Controllers;

use App\Controllers\Profile\ProfileController;
use App\Repositories\EmailVerificationRepository;
use App\Repositories\UserRepository;
use App\Requests\UpdateProfileRequest;
use App\Services\EmailVerifier;
use Core\Exceptions\ConflictException;
use Core\Exceptions\ValidationException;
use Core\Security\AuthenticatedUser;
use Core\Security\TokenVersionGuard;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayMailer;
use Tests\Support\FakeRedis;

final class ProfileControllerTest extends TestCase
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
    private EmailVerificationRepository $verifications;
    private ArrayMailer $mailer;
    private ProfileController $controller;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::SCHEMA as $statement) {
            $pdo->exec($statement);
        }

        $this->users = new UserRepository($pdo);
        $this->verifications = new EmailVerificationRepository($pdo);
        $this->mailer = new ArrayMailer();
        $this->controller = new ProfileController(
            $this->users,
            new TokenVersionGuard(new FakeRedis(), $this->users),
            new EmailVerifier($this->verifications, $this->mailer)
        );

        $this->users->create('Ana Souza', 'ana_souza', 'ana@example.com', password_hash('secret123', PASSWORD_DEFAULT), 'user');
    }

    public function testUpdateChangesTheEditableFields(): void
    {
        $request = new UpdateProfileRequest();
        $request->name = 'Ana Paula';
        $request->username = 'ana_paula';

        $response = $this->controller->update($this->user(), $request);

        $this->assertSame(200, $response->status());
        $this->assertSame('Ana Paula', $response->data()['name']);
        $this->assertSame('ana_paula', $response->data()['username']);
    }

    public function testUpdateRejectsAUsernameTakenByAnotherAccount(): void
    {
        $this->users->create('Bob', 'bob', 'bob@example.com', password_hash('secret123', PASSWORD_DEFAULT), 'user');

        $request = new UpdateProfileRequest();
        $request->username = 'bob';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->user(), $request);
    }

    public function testUpdateRejectsAnEmailTakenByAnotherAccount(): void
    {
        $this->users->create('Bob', 'bob', 'bob@example.com', password_hash('secret123', PASSWORD_DEFAULT), 'user');

        $request = new UpdateProfileRequest();
        $request->email = 'bob@example.com';

        $this->expectException(ConflictException::class);

        $this->controller->update($this->user(), $request);
    }

    public function testChangingPasswordRequiresTheCurrentOne(): void
    {
        $request = new UpdateProfileRequest();
        $request->password = 'new-secret-123';

        $this->expectException(ValidationException::class);

        $this->controller->update($this->user(), $request);
    }

    public function testChangingPasswordRevokesPreviouslyIssuedTokens(): void
    {
        $request = new UpdateProfileRequest();
        $request->password = 'new-secret-123';
        $request->current_password = 'secret123';

        $this->controller->update($this->user(), $request);

        $this->assertSame(1, $this->users->versionOf(1));
        $this->assertTrue(password_verify('new-secret-123', $this->users->findById(1)->passwordHash));
    }

    public function testChangingEmailUnverifiesItAndSendsAConfirmation(): void
    {
        $this->users->markEmailVerified(1, date('Y-m-d H:i:s'));

        $request = new UpdateProfileRequest();
        $request->email = 'nova@example.com';

        $response = $this->controller->update($this->user(), $request);

        $this->assertSame(200, $response->status());
        $this->assertNull($response->data()['email_verified_at']);
        $this->assertCount(1, $this->mailer->sent);
        $this->assertSame('nova@example.com', $this->mailer->sent[0]['to']);
    }

    private function user(): AuthenticatedUser
    {
        return new AuthenticatedUser(1, 'ana@example.com', 'user');
    }
}
