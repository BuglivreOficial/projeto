<?php
namespace App\Controllers\Billing;

use App\Services\VipManager;
use Core\Attributes\Router;
use Core\Billing\BillingGatewayFactory;
use Core\Http\Request;
use Core\Http\Response;
use Stripe\Webhook;
use Throwable;

/**
 * Receives the Stripe webhook and applies confirmed payments to the VIP subscription. Stripe cannot
 * authenticate, so the endpoint is public and every request is validated through its signature.
 */
final class StripeWebhookController
{
    private VipManager $vip;
    private string $webhookSecret;

    /**
     * Dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(?VipManager $vip = null, ?string $webhookSecret = null)
    {
        $config = BillingGatewayFactory::config();

        $this->vip = $vip ?? VipManager::fromConfig();
        $this->webhookSecret = $webhookSecret ?? (string) ($config['webhook_secret'] ?? '');
    }

    #[Router('/webhooks/stripe', methods: ['POST'])]
    public function handle(Request $request): Response
    {
        $event = $this->event($request);

        if ($event === null) {
            return Response::error('Invalid signature.', 400);
        }

        if (($event['type'] ?? '') === 'payment_intent.succeeded') {
            $providerId = (string) ($event['data']['object']['id'] ?? '');

            if ($providerId !== '') {
                $this->vip->confirmPayment('stripe', $providerId);
            }
        }

        // Every other event is acknowledged so Stripe stops retrying it.
        return Response::json(null, 200, 'Event received.');
    }

    /**
     * Verify the signature and decode the event, or return null when the request cannot be trusted.
     * @param Request $request Incoming webhook request
     */
    private function event(Request $request): ?array
    {
        $signature = $request->header('Stripe-Signature');

        if ($signature === null || $this->webhookSecret === '') {
            return null;
        }

        try {
            return Webhook::constructEvent($request->rawBody(), $signature, $this->webhookSecret)->toArray();
        } catch (Throwable $exception) {
            return null;
        }
    }
}
