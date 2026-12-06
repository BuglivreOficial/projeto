<?php
namespace Tests\Controllers;

use App\Controllers\Billing\VipController;
use App\Repositories\UserRepository;
use App\Repositories\VipSubscriptionRepository;
use App\Services\VipManager;
use Core\Exceptions\NotFoundException;
use Core\Security\AuthenticatedUser;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayBillingGateway;

final class VipControllerTest extends TestCase
{
    private PDO $pdo;
    private UserRepository $users;
    private VipManager $manager;
    private VipController $controller;
    private int $userId;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);

        foreach (self::schema() as $statement) {
            $this->pdo->exec($statement);
        }

        $this->users = new UserRepository($this->pdo);
        $this->manager = new VipManager(
            new VipSubscriptionRepository($this->pdo),
            $this->users,
            new ArrayBillingGateway(),
            ['amount' => 299, 'currency' => 'brl', 'duration_days' => 30]
        );
        $this->controller = new VipController($this->manager, $this->users);

        $this->userId = $this->users->create('Ana', 'ana', 'ana@example.com', 'hashed', 'user')->id;
    }

    public function testShowReturnsTheVipStatus(): void
    {
        $response = $this->controller->show($this->user());

        $this->assertSame(200, $response->status());
        $this->assertFalse($response->data()['is_vip']);
        $this->assertSame(299, $response->data()['price']['amount']);
    }

    public function testCheckoutCreatesAPendingSubscription(): void
    {
        $response = $this->controller->checkout($this->user());

        $this->assertSame(201, $response->status());
        $this->assertSame('pending', $response->data()['status']);
        $this->assertNotNull($response->data()['qr_code']);
    }

    public function testSubscriptionReturnsTheOwnedCheckout(): void
    {
        $created = $this->controller->checkout($this->user())->data();

        $response = $this->controller->subscription($this->user(), (string) $created['id']);

        $this->assertSame(200, $response->status());
        $this->assertSame($created['id'], $response->data()['id']);
    }

    public function testSubscriptionRejectsAnotherUsersCheckout(): void
    {
        $created = $this->controller->checkout($this->user())->data();
        $other = $this->users->create('Bob', 'bob', 'bob@example.com', 'hashed', 'user');

        $this->expectException(NotFoundException::class);

        $this->controller->subscription(new AuthenticatedUser($other->id, 'bob@example.com', 'user'), (string) $created['id']);
    }

    private function user(): AuthenticatedUser
    {
        return new AuthenticatedUser($this->userId, 'ana@example.com', 'user');
    }

    /**
     * @return list<string>
     */
    private static function schema(): array
    {
        return [
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                role TEXT NOT NULL,
                banned_at TEXT NULL,
                token_version INTEGER NOT NULL DEFAULT 0,
                email_verified_at TEXT NULL,
                vip_expires_at TEXT NULL
            )',
            'CREATE TABLE vip_subscriptions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL,
                provider TEXT NOT NULL DEFAULT \'mercadopago\',
                provider_id TEXT NOT NULL UNIQUE,
                status TEXT NOT NULL DEFAULT \'pending\',
                amount INTEGER NOT NULL,
                currency TEXT NOT NULL DEFAULT \'BRL\',
                qr_code TEXT NULL,
                qr_code_png TEXT NULL,
                qr_code_svg TEXT NULL,
                qr_expires_at TEXT NULL,
                paid_at TEXT NULL,
                vip_expires_at TEXT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
            )',
        ];
    }
}
