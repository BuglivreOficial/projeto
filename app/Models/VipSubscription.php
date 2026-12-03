<?php
namespace App\Models;

/**
 * A single VIP checkout: the PIX charge created for the user and, once the provider confirms it,
 * the paid window it unlocked. A user may accumulate several rows over time; only the paid ones
 * extend the VIP window.
 */
final class VipSubscription
{
    /** Waiting for the payer to complete the PIX payment. */
    public const STATUS_PENDING = 'pending';

    /** Paid and applied: the VIP window is active. */
    public const STATUS_PAID = 'paid';

    /** The QR code expired or the charge failed before the payment. */
    public const STATUS_FAILED = 'failed';

    /**
     * @param int $id Primary key
     * @param int $userId Buyer
     * @param string $provider Payment provider that issued the charge
     * @param string $providerId Identifier of the charge in the provider
     * @param string $status One of the STATUS_* constants
     * @param int $amount Amount in the smallest currency unit (cents)
     * @param string $currency Three-letter ISO currency code
     * @param string|null $qrCode Copy-and-paste PIX payload
     * @param string|null $qrCodePng Public URL of the QR code image (PNG)
     * @param string|null $qrCodeSvg Public URL of the QR code image (SVG)
     * @param string|null $qrExpiresAt Timestamp the QR code stops being payable
     * @param string|null $paidAt Timestamp the payment was confirmed
     * @param string|null $vipExpiresAt Timestamp the granted VIP window ends
     * @param string|null $createdAt Timestamp the checkout was created
     */
    public function __construct(
        public readonly int $id,
        public readonly int $userId,
        public readonly string $provider,
        public readonly string $providerId,
        public readonly string $status,
        public readonly int $amount,
        public readonly string $currency,
        public readonly ?string $qrCode = null,
        public readonly ?string $qrCodePng = null,
        public readonly ?string $qrCodeSvg = null,
        public readonly ?string $qrExpiresAt = null,
        public readonly ?string $paidAt = null,
        public readonly ?string $vipExpiresAt = null,
        public readonly ?string $createdAt = null
    ) {}

    /**
     * Build a subscription from a row of the vip_subscriptions table.
     * @param array $row Row of the vip_subscriptions table
     */
    public static function fromRow(array $row): self
    {
        return new self(
            (int) $row['id'],
            (int) $row['user_id'],
            (string) $row['provider'],
            (string) $row['provider_id'],
            (string) $row['status'],
            (int) $row['amount'],
            (string) $row['currency'],
            isset($row['qr_code']) ? (string) $row['qr_code'] : null,
            isset($row['qr_code_png']) ? (string) $row['qr_code_png'] : null,
            isset($row['qr_code_svg']) ? (string) $row['qr_code_svg'] : null,
            isset($row['qr_expires_at']) ? (string) $row['qr_expires_at'] : null,
            isset($row['paid_at']) ? (string) $row['paid_at'] : null,
            isset($row['vip_expires_at']) ? (string) $row['vip_expires_at'] : null,
            isset($row['created_at']) ? (string) $row['created_at'] : null
        );
    }

    /**
     * Whether the payment was confirmed and the VIP window applied.
     */
    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }

    /**
     * Public representation of the checkout, including the PIX data the client renders.
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'qr_code' => $this->qrCode,
            'qr_code_png' => $this->qrCodePng,
            'qr_code_svg' => $this->qrCodeSvg,
            'qr_expires_at' => $this->qrExpiresAt,
            'paid_at' => $this->paidAt,
            'vip_expires_at' => $this->vipExpiresAt,
            'created_at' => $this->createdAt,
        ];
    }
}
