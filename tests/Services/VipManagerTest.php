<?php
namespace Tests\Services;

use App\Models\VipSubscription;
use App\Repositories\UserRepository;
use App\Repositories\VipSubscriptionRepository;
use App\Services\VipManager;
use Core\Exceptions\HttpException;
use Core\Exceptions\NotFoundException;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayBillingGateway;

final class VipManagerTest extends TestCase
{
    private PDO $pdo;
    private UserRepository $users;
    private VipSubscriptionRepository $subscriptions;
    private ArrayBillingGateway $gateway;
    private VipManager $manager;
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
        $this->subscriptions = new VipSubscriptionRepository($this->pdo);
        $this->gateway = new ArrayBillingGateway();
        $this->manager = new VipManager($this->subscriptions, $this->users, $this->gateway, [
            'amount' => 299,
            'currency' => 'brl',
            'duration_days' => 30,
        ]);

        $this->userId = $this->users->create('Ana', 'ana', 'ana@example.com', 'hashed', 'user')->id;
    }

    public function testStartCheckoutStoresAPendingSubscriptionWithTheQr(): void
    {
        $subscription = $this->manager->startCheckout($this->user());

        $this->assertSame(VipSubscription::STATUS_PENDING, $subscription->status);
        $this->assertSame(299, $subscription->amount);
        $this->assertSame('BRL', $subscription->currency);
        $this->assertNotNull($subscription->qrCode);
        $this->assertCount(1, $this->gateway->charges);
        $this->assertSame(299, $this->gateway->charges[0]['amount']);
    }

    public function testConfirmPaymentGrantsVip(): void
    {
        $subscription = $this->manager->startCheckout($this->user());

        $updated = $this->manager->confirmPayment('mercadopago', $subscription->providerId);

        $this->assertNotNull($updated);
        $this->assertTrue($updated->isVip());
        $this->assertTrue($this->subscriptions->findById($subscription->id)->isPaid());
    }

    public function testConfirmPaymentIsIdempotent(): void
    {
        $subscription = $this->manager->startCheckout($this->user());

        $this->assertNotNull($this->manager->confirmPayment('mercadopago', $subscription->providerId));
        $this->assertNull($this->manager->confirmPayment('mercadopago', $subscription->providerId));
    }

    public function testConfirmPaymentExtendsAnActiveWindow(): void
    {
        $user = $this->user();
        $buyer = $this->manager->confirmPayment('mercadopago', $this->manager->startCheckout($user)->providerId);

        $second = $this->manager->startCheckout($buyer);
        $renewed = $this->manager->confirmPayment('mercadopago', $second->providerId);

        $this->assertGreaterThan(strtotime($buyer->vipExpiresAt), strtotime($renewed->vipExpiresAt));
    }

    public function testConfirmPaymentIgnoresAnUnknownCharge(): void
    {
        $this->assertNull($this->manager->confirmPayment('mercadopago', 'mp_unknown'));
    }

    public function testSubscriptionForRejectsAForeignCheckout(): void
    {
        $subscription = $this->manager->startCheckout($this->user());
        $other = $this->users->create('Bob', 'bob', 'bob@example.com', 'hashed', 'user');

        $this->expectException(NotFoundException::class);

        $this->manager->subscriptionFor($other, $subscription->id);
    }

    public function testStatusReportsTheWindowAndThePrice(): void
    {
        $status = $this->manager->status($this->user());

        $this->assertFalse($status['is_vip']);
        $this->assertSame(['amount' => 299, 'currency' => 'BRL'], $status['price']);
        $this->assertSame(30, $status['duration_days']);
        $this->assertTrue($status['available']);
    }

    public function testCheckoutFailsWhenTheGatewayIsNotConfigured(): void
    {
        $manager = new VipManager($this->subscriptions, $this->users, null, [
            'amount' => 299,
            'currency' => 'brl',
            'duration_days' => 30,
        ]);

        $this->expectException(HttpException::class);

        $manager->startCheckout($this->user());
    }

    private function user(): \App\Models\User
    {
        return $this->users->findById($this->userId);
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
