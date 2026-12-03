<?php
namespace Tests\Support;

use Core\Billing\BillingGateway;
use Core\Billing\PixPayment;

/**
 * In-memory billing gateway used by the tests: it records every charge and returns a canned PIX
 * QR code, so the VIP flow can be exercised without reaching Stripe.
 */
final class ArrayBillingGateway implements BillingGateway
{
    /** @var list<array{amount: int, currency: string, description: string, metadata: array}> Charges created so far */
    public array $charges = [];

    public function __construct(private bool $available = true) {}

    public function createPixPayment(int $amount, string $currency, string $description, array $metadata = []): PixPayment
    {
        $this->charges[] = compact('amount', 'currency', 'description', 'metadata');

        return new PixPayment(
            'pi_test_' . count($this->charges),
            PixPayment::STATUS_PENDING,
            '00020126-test-pix-payload',
            'https://example.test/qr.png',
            'https://example.test/qr.svg',
            time() + 3600,
            'https://example.test/instructions'
        );
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }
}
