<?php
namespace App\Repositories;

use App\Models\VipSubscription;
use Core\Billing\PixPayment;
use PDO;

final class VipSubscriptionRepository
{
    public function __construct(private PDO $pdo) {}

    /**
     * Store a new pending checkout carrying the PIX charge returned by the gateway.
     * @param int $userId Buyer
     * @param int $amount Amount in the smallest currency unit (cents)
     * @param string $currency Three-letter ISO currency code
     * @param string $provider Payment provider that issued the charge
     */
    public function create(int $userId, int $amount, string $currency, string $provider, PixPayment $payment): VipSubscription
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO vip_subscriptions
                 (user_id, provider, provider_id, status, amount, currency, qr_code, qr_code_png, qr_code_svg, qr_expires_at)
             VALUES
                 (:user_id, :provider, :provider_id, :status, :amount, :currency, :qr_code, :qr_code_png, :qr_code_svg, :qr_expires_at)'
        );

        $statement->execute([
            'user_id' => $userId,
            'provider' => $provider,
            'provider_id' => $payment->id,
            'status' => VipSubscription::STATUS_PENDING,
            'amount' => $amount,
            'currency' => strtoupper($currency),
            'qr_code' => $payment->qrCode,
            'qr_code_png' => $payment->qrCodePng,
            'qr_code_svg' => $payment->qrCodeSvg,
            'qr_expires_at' => $payment->expiresAt === null ? null : date('Y-m-d H:i:s', $payment->expiresAt),
        ]);

        return $this->findById((int) $this->pdo->lastInsertId());
    }

    /**
     * @param int $id Primary key
     */
    public function findById(int $id): ?VipSubscription
    {
        $statement = $this->pdo->prepare('SELECT * FROM vip_subscriptions WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $id]);

        return $this->first($statement->fetch());
    }

    /**
     * Resolve the checkout a provider charge belongs to, used by the webhook.
     * @param string $provider Payment provider that issued the charge
     * @param string $providerId Identifier of the charge in the provider
     */
    public function findByProviderId(string $provider, string $providerId): ?VipSubscription
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM vip_subscriptions WHERE provider = :provider AND provider_id = :provider_id LIMIT 1'
        );

        $statement->execute(['provider' => $provider, 'provider_id' => $providerId]);

        return $this->first($statement->fetch());
    }

    /**
     * Most recent checkout of a user, whatever its status.
     * @param int $userId Account
     */
    public function latestForUser(int $userId): ?VipSubscription
    {
        $statement = $this->pdo->prepare(
            'SELECT * FROM vip_subscriptions WHERE user_id = :user_id ORDER BY id DESC LIMIT 1'
        );

        $statement->execute(['user_id' => $userId]);

        return $this->first($statement->fetch());
    }

    /**
     * Mark a pending charge as paid, recording the VIP window it unlocked. The status guard makes
     * the operation atomic, so a webhook delivered twice only applies the payment once.
     * @param int $id Primary key
     * @param string $paidAt Confirmation timestamp, written by the application timezone
     * @param string $vipExpiresAt End of the granted VIP window, written by the application timezone
     * @return bool Whether this call was the one that flipped the charge to paid
     */
    public function claimPaid(int $id, string $paidAt, string $vipExpiresAt): bool
    {
        $statement = $this->pdo->prepare(
            'UPDATE vip_subscriptions
             SET status = :status, paid_at = :paid_at, vip_expires_at = :vip_expires_at
             WHERE id = :id AND status = :pending'
        );

        $statement->execute([
            'status' => VipSubscription::STATUS_PAID,
            'paid_at' => $paidAt,
            'vip_expires_at' => $vipExpiresAt,
            'id' => $id,
            'pending' => VipSubscription::STATUS_PENDING,
        ]);

        return $statement->rowCount() > 0;
    }

    /**
     * @param array|false $row Fetched row
     */
    private function first(array|false $row): ?VipSubscription
    {
        return $row === false ? null : VipSubscription::fromRow($row);
    }
}
