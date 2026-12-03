<?php
namespace Core\Billing;

use Core\Exceptions\HttpException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Billing gateway backed by Stripe. A one-time PIX charge is a PaymentIntent created and confirmed
 * in a single call; the "next_action" it returns carries the QR code the payer scans in their
 * banking app, while the confirmation itself arrives later through the provider webhook.
 */
final class StripeGateway implements BillingGateway
{
    private StripeClient $client;

    /**
     * @param string $secret Stripe secret key (sk_live_... or sk_test_...)
     */
    public function __construct(private string $secret)
    {
        $this->client = new StripeClient($this->secret);
    }

    public function createPixPayment(int $amount, string $currency, string $description, array $metadata = []): PixPayment
    {
        try {
            $intent = $this->client->paymentIntents->create([
                'amount' => $amount,
                'currency' => $currency,
                'description' => $description,
                'payment_method_types' => ['pix'],
                'metadata' => $metadata,
                'confirm' => true,
            ]);
        } catch (ApiErrorException $exception) {
            // The provider rejected the charge (PIX not enabled, invalid amount, ...): the caller
            // gets a generic error instead of leaking the upstream message to the client.
            throw new HttpException('Unable to start the payment. Please try again later.', 502);
        }

        $data = $intent->toArray();
        $qr = $data['next_action']['pix_display_qr_code'] ?? [];

        return new PixPayment(
            (string) ($data['id'] ?? ''),
            (string) ($data['status'] ?? PixPayment::STATUS_PENDING),
            isset($qr['data']) ? (string) $qr['data'] : null,
            isset($qr['image_url_png']) ? (string) $qr['image_url_png'] : null,
            isset($qr['image_url_svg']) ? (string) $qr['image_url_svg'] : null,
            isset($qr['expires_at']) ? (int) $qr['expires_at'] : null,
            isset($qr['hosted_instructions_url']) ? (string) $qr['hosted_instructions_url'] : null
        );
    }

    public function isAvailable(): bool
    {
        return $this->secret !== '';
    }
}
