<?php
namespace Tests\Support;

use Core\Billing\BillingGateway;
use Core\Billing\PixPayment;

/**
 * In-memory billing gateway used by the tests: it records every charge and returns a canned PIX
 * QR code, so the VIP flow can be exercised without reaching Mercado Pago. The provider
 * confirmation is simulated with {@see approve()}.
 */
final class ArrayBillingGateway implements BillingGateway
{
    /** @var list<array{amount: int, currency: string, description: string, metadata: array}> Charges created so far */
    public array $charges = [];

    /** @var array<string, PixPayment> Charges indexed by their provider id */
    private array $payments = [];

    public function __construct(private bool $available = true) {}

    public function createPixPayment(int $amount, string $currency, string $description, array $metadata = []): PixPayment
    {
        $this->charges[] = compact('amount', 'currency', 'description', 'metadata');

        $payment = new PixPayment(
            'mp_test_' . count($this->charges),
            PixPayment::STATUS_PENDING,
            '00020126-test-pix-payload',
            'data:image/png;base64,dGVzdA==',
            null,
            time() + 3600,
            'https://example.test/ticket'
        );

        $this->payments[$payment->id] = $payment;

        return $payment;
    }

    public function findPayment(string $providerId): ?PixPayment
    {
        return $this->payments[$providerId] ?? null;
    }

    /**
     * Simulate the provider confirming a charge, as the real webhook status fetch would report it.
     * @param string $providerId Identifier returned by createPixPayment()
     */
    public function approve(string $providerId): void
    {
        if (!isset($this->payments[$providerId])) {
            return;
        }

        $payment = $this->payments[$providerId];

        $this->payments[$providerId] = new PixPayment(
            $payment->id,
            PixPayment::STATUS_SUCCEEDED,
            $payment->qrCode,
            $payment->qrCodePng,
            $payment->qrCodeSvg,
            $payment->expiresAt,
            $payment->instructionsUrl
        );
    }

    public function isAvailable(): bool
    {
        return $this->available;
    }
}
