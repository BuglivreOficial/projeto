<?php
namespace Tests\Repositories;

use App\Repositories\PasswordResetRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class PasswordResetRepositoryTest extends TestCase
{
    private const SCHEMA = 'CREATE TABLE password_resets (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        email TEXT NOT NULL,
        token_hash TEXT NOT NULL UNIQUE,
        expires_at TEXT NOT NULL,
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )';

    private PasswordResetRepository $resets;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(self::SCHEMA);

        $this->resets = new PasswordResetRepository($pdo);
    }

    public function testReturnsEmailForValidToken(): void
    {
        $this->resets->create('ana@example.com', hash('sha256', 'tok'), date('Y-m-d H:i:s', time() + 60));

        $this->assertSame('ana@example.com', $this->resets->emailForValidToken(hash('sha256', 'tok')));
    }

    public function testReturnsNullForUnknownToken(): void
    {
        $this->assertNull($this->resets->emailForValidToken(hash('sha256', 'missing')));
    }

    public function testReturnsNullForExpiredToken(): void
    {
        $this->resets->create('ana@example.com', hash('sha256', 'tok'), date('Y-m-d H:i:s', time() - 60));

        $this->assertNull($this->resets->emailForValidToken(hash('sha256', 'tok')));
    }

    public function testReplacesThePreviousTokenOfTheSameEmail(): void
    {
        $this->resets->create('ana@example.com', hash('sha256', 'old'), date('Y-m-d H:i:s', time() + 60));
        $this->resets->create('ana@example.com', hash('sha256', 'new'), date('Y-m-d H:i:s', time() + 60));

        $this->assertNull($this->resets->emailForValidToken(hash('sha256', 'old')));
        $this->assertSame('ana@example.com', $this->resets->emailForValidToken(hash('sha256', 'new')));
    }

    public function testDeleteByEmailRemovesTokens(): void
    {
        $this->resets->create('ana@example.com', hash('sha256', 'tok'), date('Y-m-d H:i:s', time() + 60));

        $this->resets->deleteByEmail('ana@example.com');

        $this->assertNull($this->resets->emailForValidToken(hash('sha256', 'tok')));
    }
}
