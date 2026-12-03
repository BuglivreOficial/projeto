<?php
namespace Core\Billing;

/**
 * A PIX charge returned by the billing gateway: the payer scans the QR code and the provider
 * confirms the payment later, so the charge is identified by "id" when the webhook arrives.
 */
final class PixPayment
{
    /** Created and waiting for the payer to scan the QR code. */
    public const STATUS_PENDING = 'pending';

    /** Already paid at creation time (rare; the webhook normally confirms it). */
    public const STATUS_SUCCEEDED = 'succeeded';

    /**
     * @param string $id Provider identifier of the charge
     * @param string $status Provider status of the charge
     * @param string|null $qrCode Copy-and-paste PIX payload
     * @param string|null $qrCodePng Public URL of the QR code image (PNG)
     * @param string|null $qrCodeSvg Public URL of the QR code image (SVG)
     * @param int|null $expiresAt Unix timestamp after which the QR code is no longer payable
     * @param string|null $instructionsUrl Hosted page with the payment instructions
     */
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly ?string $qrCode = null,
        public readonly ?string $qrCodePng = null,
        public readonly ?string $qrCodeSvg = null,
        public readonly ?int $expiresAt = null,
        public readonly ?string $instructionsUrl = null
    ) {}

    /**
     * Whether the provider already reports the charge as paid.
     */
    public function isPaid(): bool
    {
        return $this->status === self::STATUS_SUCCEEDED;
    }
}
