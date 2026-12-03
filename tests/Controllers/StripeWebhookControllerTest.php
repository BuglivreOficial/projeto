<?php
namespace Tests\Controllers;

use App\Controllers\Billing\StripeWebhookController;
use App\Repositories\UserRepository;
use App\Repositories\VipSubscriptionRepository;
use App\Services\VipManager;
use Core\Http\Request;
use PDO;
use PHPUnit\Framework\TestCase;
use Tests\Support\ArrayBillingGateway;

final class StripeWebhookControllerTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';

    private PDO $pdo;
    private UserRepository $users;
    private VipManager $manager;
    private StripeWebhookController $controller;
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
        $this->controller = new StripeWebhookController($this->manager, self::SECRET);

        $this->userId = $this->users->create('Ana', 'ana', 'ana@example.com', 'hashed', 'user')->id;
    }

    public function testAppliesAPaidPaymentIntent(): void
    {
        $this->manager->startCheckout($this->users->findById($this->userId));
        $payload = $this->event('payment_intent.succeeded', 'pi_test_1');

        $response = $this->controller->handle($this->request($payload, $this->signature($payload)));

        $this->assertSame(200, $response->status());
        $this->assertTrue($this->users->findById($this->userId)->isVip());
    }

    public function testRejectsAnInvalidSignature(): void
    {
        $payload = $this->event('payment_intent.succeeded', 'pi_test_1');

        $response = $this->controller->handle($this->request($payload, 't=1,v1=deadbeef'));

        $this->assertSame(400, $response->status());
        $this->assertFalse($this->users->findById($this->userId)->isVip());
    }

    public function testAcknowledgesAnUnknownCharge(): void
    {
        $payload = $this->event('payment_intent.succeeded', 'pi_unknown');

        $response = $this->controller->handle($this->request($payload, $this->signature($payload)));

        $this->assertSame(200, $response->status());
        $this->assertFalse($this->users->findById($this->userId)->isVip());
    }

    private function request(string $payload, string $signature): Request
    {
        return new Request('POST', '/webhooks/stripe', '127.0.0.1', [], ['Stripe-Signature' => $signature], [], [], $payload);
    }

    private function event(string $type, string $providerId): string
    {
        return (string) json_encode([
            'type' => $type,
            'data' => ['object' => ['id' => $providerId]],
        ]);
    }

    private function signature(string $payload): string
    {
        $timestamp = time();

        return 't=' . $timestamp . ',v1=' . hash_hmac('sha256', $timestamp . '.' . $payload, self::SECRET);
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
                provider TEXT NOT NULL DEFAULT \'stripe\',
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
