<?php
namespace Core\Billing;

/**
 * Payment backend used by the VIP checkout. Implementations create a one-time PIX charge whose
 * confirmation arrives asynchronously through the provider webhook, so the gateway never activates
 * the subscription itself. The gateway is optional: when none is configured the checkout answers
 * as unavailable and the rest of the API keeps working.
 */
interface BillingGateway
{
    /**
     * Create a one-time PIX charge.
     * @param int $amount Amount in the smallest currency unit (cents)
     * @param string $currency Three-letter ISO currency code (PIX only supports "brl")
     * @param string $description Human readable description shown on the receipt
     * @param array $metadata Key/value pairs attached to the charge, used to link it back to the buyer
     */
    public function createPixPayment(int $amount, string $currency, string $description, array $metadata = []): PixPayment;

    /**
     * Whether the gateway is configured and ready to accept charges.
     */
    public function isAvailable(): bool;
}
