<?php
namespace App\Controllers\Billing;

use App\Services\VipManager;
use Core\Attributes\Router;
use Core\Billing\BillingGateway;
use Core\Billing\BillingGatewayFactory;
use Core\Http\Request;
use Core\Http\Response;
use MercadoPago\Webhook\WebhookSignatureValidator;
use Throwable;

/**
 * Receives the Mercado Pago webhook and applies confirmed payments to the VIP subscription.
 * Mercado Pago cannot authenticate, so the endpoint is public. The notification only carries the
 * payment id, so the current status is always fetched back from the provider before the VIP window
 * is granted — that re-read is the trust boundary. The "x-signature" header is verified when the
 * provider sends one, but it is not mandatory: Mercado Pago does not sign every notification (the
 * QR Code events arrive unsigned).
 */
final class MercadoPagoWebhookController
{
    /** Provider name stored with the charge, shared with VipManager. */
    private const PROVIDER = 'mercadopago';

    private VipManager $vip;
    private ?BillingGateway $gateway;
    private string $webhookSecret;

    /**
     * Dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(?VipManager $vip = null, ?BillingGateway $gateway = null, ?string $webhookSecret = null)
    {
        $config = BillingGatewayFactory::config();

        $this->vip = $vip ?? VipManager::fromConfig();
        $this->gateway = $gateway ?? BillingGatewayFactory::fromConfig();
        $this->webhookSecret = $webhookSecret ?? (string) ($config['webhook_secret'] ?? '');
    }

    #[Router('/webhooks/mercadopago', methods: ['POST'])]
    public function handle(Request $request): Response
    {
        $paymentId = $this->paymentId($request);

        if (!$this->isTrusted($request, $paymentId)) {
            return Response::error('Invalid signature.', 400);
        }

        if ($paymentId !== null && $this->gateway !== null) {
            $payment = $this->gateway->findPayment($paymentId);

            if ($payment !== null && $payment->isPaid()) {
                $this->vip->confirmPayment(self::PROVIDER, $paymentId);
            }
        }

        // Every notification is acknowledged so Mercado Pago stops retrying it.
        return Response::json(null, 200, 'Event received.');
    }

    /**
     * Identifier of the payment the notification refers to, from the body or the query string.
     */
    private function paymentId(Request $request): ?string
    {
        $data = $request->input()['data'] ?? [];
        $id = is_array($data) ? ($data['id'] ?? null) : null;

        if ($id === null) {
            $id = $request->query('data.id');
        }

        return is_scalar($id) ? (string) $id : null;
    }

    /**
     * Verify the notification signature when the provider sends one; anything carrying an invalid
     * signature cannot be trusted. Unsigned notifications (QR Code events) are accepted because the
     * VIP is only granted for a charge the provider itself reports as approved.
     */
    private function isTrusted(Request $request, ?string $paymentId): bool
    {
        $signature = $request->header('x-signature');

        if ($signature === null) {
            return true;
        }

        try {
            WebhookSignatureValidator::validate(
                $signature,
                $request->header('x-request-id'),
                $paymentId,
                $this->webhookSecret
            );

            return true;
        } catch (Throwable $exception) {
            return false;
        }
    }
}
