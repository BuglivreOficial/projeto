<?php
namespace Core\Billing;

use Core\Exceptions\HttpException;
use DateTimeImmutable;
use MercadoPago\Client\Payment\PaymentClient;
use MercadoPago\MercadoPagoConfig;
use MercadoPago\Resources\Payment;
use Throwable;

/**
 * Billing gateway backed by Mercado Pago. A one-time PIX charge is a payment created with
 * payment_method_id "pix"; the response carries the copy-and-paste payload and the QR image the
 * payer scans in their banking app, while the confirmation arrives later through the provider
 * webhook (which only sends the payment id, so the status is fetched back here).
 */
final class MercadoPagoGateway implements BillingGateway
{
    private PaymentClient $client;

    /**
     * @param string $accessToken Mercado Pago seller access token (APP_USR-... / TEST-...)
     */
    public function __construct(private string $accessToken)
    {
        MercadoPagoConfig::setAccessToken($this->accessToken);
        $this->client = new PaymentClient();
    }

    public function createPixPayment(int $amount, string $currency, string $description, array $metadata = []): PixPayment
    {
        try {
            $payment = $this->client->create([
                'transaction_amount' => round($amount / 100, 2),
                'description' => $description,
                'payment_method_id' => 'pix',
                'date_of_expiration' => (new DateTimeImmutable('+1 day'))->format('Y-m-d\TH:i:s.vP'),
                'payer' => [
                    'email' => (string) ($metadata['email'] ?? ''),
                ],
            ]);
        } catch (Throwable $exception) {
            // The provider rejected the charge (PIX not enabled, invalid amount, ...): the caller
            // gets a generic error instead of leaking the upstream message to the client.
            throw new HttpException('Unable to start the payment. Please try again later.', 502);
        }

        return $this->toPixPayment($payment);
    }

    public function findPayment(string $providerId): ?PixPayment
    {
        try {
            return $this->toPixPayment($this->client->get((int) $providerId));
        } catch (Throwable $exception) {
            return null;
        }
    }

    public function isAvailable(): bool
    {
        return $this->accessToken !== '';
    }

    /**
     * Map the provider payment onto the gateway DTO the application understands.
     * @param Payment $payment Payment resource returned by the SDK
     */
    private function toPixPayment(Payment $payment): PixPayment
    {
        $qr = $payment->point_of_interaction->transaction_data ?? null;
        $expiresAt = is_string($payment->date_of_expiration) ? strtotime($payment->date_of_expiration) : false;

        return new PixPayment(
            (string) ($payment->id ?? ''),
            $payment->status === 'approved' ? PixPayment::STATUS_SUCCEEDED : PixPayment::STATUS_PENDING,
            $qr?->qr_code,
            $qr?->qr_code_base64 !== null ? 'data:image/png;base64,' . $qr->qr_code_base64 : null,
            null,
            $expiresAt === false ? null : $expiresAt,
            $qr?->ticket_url
        );
    }
}
