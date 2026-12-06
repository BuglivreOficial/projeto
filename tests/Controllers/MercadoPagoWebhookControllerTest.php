<?php
namespace Tests\Controllers;

use App\Controllers\Billing\MercadoPagoWebhookController;
use App\Repositories\UserRepository;
use App\Repositories\VipSubscriptionRepository;
use App\Services\VipManager;
use Core\Http\Request;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayBillingGateway;

final class MercadoPagoWebhookControllerTest extends TestCase
{
    private const SECRET = 'webhook_secret_test';
    private const REQUEST_ID = 'req-1';

    private PDO $pdo;
    private UserRepository $users;
    private ArrayBillingGateway $gateway;
    private VipManager $manager;
    private MercadoPagoWebhookController $controller;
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
        $this->gateway = new ArrayBillingGateway();
        $this->manager = new VipManager(
            new VipSubscriptionRepository($this->pdo),
            $this->users,
            $this->gateway,
            ['amount' => 299, 'currency' => 'brl', 'duration_days' => 30]
        );
        $this->controller = new MercadoPagoWebhookController($this->manager, $this->gateway, self::SECRET);

        $this->userId = $this->users->create('Ana', 'ana', 'ana@example.com', 'hashed', 'user')->id;
    }

    public function testAppliesAnApprovedPayment(): void
    {
        $subscription = $this->manager->startCheckout($this->users->findById($this->userId));
        $this->gateway->approve($subscription->providerId);

        $response = $this->controller->handle($this->request($subscription->providerId));

        $this->assertSame(200, $response->status());
        $this->assertTrue($this->users->findById($this->userId)->isVip());
    }

    public function testIgnoresAPendingPayment(): void
    {
        $subscription = $this->manager->startCheckout($this->users->findById($this->userId));

        $response = $this->controller->handle($this->request($subscription->providerId));

        $this->assertSame(200, $response->status());
        $this->assertFalse($this->users->findById($this->userId)->isVip());
    }

    public function testAcceptsAnUnsignedNotification(): void
    {
        // QR Code notifications are delivered without the "x-signature" header.
        $subscription = $this->manager->startCheckout($this->users->findById($this->userId));
        $this->gateway->approve($subscription->providerId);

        $response = $this->controller->handle($this->unsignedRequest($subscription->providerId));

        $this->assertSame(200, $response->status());
        $this->assertTrue($this->users->findById($this->userId)->isVip());
    }

    public function testRejectsAnInvalidSignature(): void
    {
        $response = $this->controller->handle($this->request('mp_test_1', 'ts=1,v1=deadbeef'));

        $this->assertSame(400, $response->status());
        $this->assertFalse($this->users->findById($this->userId)->isVip());
    }

    public function testAcknowledgesAnUnknownCharge(): void
    {
        $response = $this->controller->handle($this->request('mp_unknown'));

        $this->assertSame(200, $response->status());
        $this->assertFalse($this->users->findById($this->userId)->isVip());
    }

    private function request(string $paymentId, ?string $signature = null): Request
    {
        $payload = ['type' => 'payment', 'action' => 'payment.updated', 'data' => ['id' => $paymentId]];

        return new Request(
            'POST',
            '/webhooks/mercadopago',
            '127.0.0.1',
            $payload,
            ['x-signature' => $signature ?? $this->signature($paymentId), 'x-request-id' => self::REQUEST_ID],
            [],
            [],
            (string) json_encode($payload)
        );
    }

    private function signature(string $paymentId): string
    {
        $timestamp = time();
        $manifest = 'id:' . strtolower($paymentId) . ';request-id:' . self::REQUEST_ID . ';ts:' . $timestamp . ';';

        return 'ts=' . $timestamp . ',v1=' . hash_hmac('sha256', $manifest, self::SECRET);
    }

    private function unsignedRequest(string $paymentId): Request
    {
        $payload = ['type' => 'payment', 'action' => 'payment.created', 'data' => ['id' => $paymentId]];

        return new Request(
            'POST',
            '/webhooks/mercadopago',
            '127.0.0.1',
            $payload,
            [],
            [],
            [],
            (string) json_encode($payload)
        );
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
