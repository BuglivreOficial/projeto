<?php
namespace Tests\Repositories;

use App\Repositories\UserRepository;
use PDO;
use PHPUnit\Framework\TestCase;

final class UserRepositoryTest extends TestCase
{
    private UserRepository $repository;

    protected function setUp(): void
    {
        $pdo = new PDO('sqlite::memory:');
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $pdo->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL,
                banned_at TEXT NULL,
                token_version INTEGER NOT NULL DEFAULT 0
            )'
        );

        $this->repository = new UserRepository($pdo);
    }

    public function testCreateReturnsStoredUser(): void
    {
        $user = $this->repository->create('Ana Souza', 'ana_souza', 'ana@example.com', 'hashed', 'admin');

        $this->assertSame(1, $user->id);
        $this->assertSame('Ana Souza', $user->name);
        $this->assertSame('ana_souza', $user->username);
        $this->assertSame('ana@example.com', $user->email);
        $this->assertSame('admin', $user->role);
        $this->assertSame('hashed', $user->passwordHash);
    }

    public function testFindByEmailReturnsUser(): void
    {
        $this->repository->create('Ana Souza', 'ana_souza', 'ana@example.com', 'hashed', 'user');

        $user = $this->repository->findByEmail('ana@example.com');

        $this->assertNotNull($user);
        $this->assertSame('ana_souza', $user->username);
    }

    public function testFindByEmailReturnsNullWhenMissing(): void
    {
        $this->assertNull($this->repository->findByEmail('missing@example.com'));
    }

    public function testFindByUsernameReturnsUser(): void
    {
        $this->repository->create('Ana Souza', 'ana_souza', 'ana@example.com', 'hashed', 'user');

        $user = $this->repository->findByUsername('ana_souza');

        $this->assertNotNull($user);
        $this->assertSame('ana@example.com', $user->email);
    }

    public function testFindByIdReturnsUser(): void
    {
        $created = $this->repository->create('Ana Souza', 'ana_souza', 'ana@example.com', 'hashed', 'user');

        $this->assertSame($created->id, $this->repository->findById($created->id)->id);
    }

    public function testToArrayHidesPasswordHash(): void
    {
        $user = $this->repository->create('Ana Souza', 'ana_souza', 'ana@example.com', 'hashed', 'user');

        $this->assertArrayNotHasKey('password_hash', $user->toArray());
        $this->assertArrayNotHasKey('passwordHash', $user->toArray());
    }

    public function testVersionOfStartsAtZero(): void
    {
        $user = $this->repository->create('Ana Souza', 'ana_souza', 'ana@example.com', 'hashed', 'user');

        $this->assertSame(0, $this->repository->versionOf($user->id));
    }

    public function testVersionOfReturnsNullForMissingUser(): void
    {
        $this->assertNull($this->repository->versionOf(999));
    }

    public function testBumpIncrementsTheTokenVersion(): void
    {
        $user = $this->repository->create('Ana Souza', 'ana_souza', 'ana@example.com', 'hashed', 'user');

        $this->repository->bump($user->id);
        $this->repository->bump($user->id);

        $this->assertSame(2, $this->repository->versionOf($user->id));
    }
}
