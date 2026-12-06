<?php
namespace App\Services;

use App\Models\User;
use App\Models\VipSubscription;
use App\Repositories\UserRepository;
use App\Repositories\VipSubscriptionRepository;
use Core\Billing\BillingGateway;
use Core\Billing\BillingGatewayFactory;
use Core\Database\Database;
use Core\Exceptions\HttpException;
use Core\Exceptions\NotFoundException;

/**
 * Orchestrates the VIP subscription: it starts a PIX checkout, applies a payment confirmed by the
 * provider and reports the current window. The MySQL rows are the source of truth; the payment
 * provider only tells us when a charge was paid.
 */
final class VipManager
{
    /**
     * @param VipSubscriptionRepository $subscriptions Persistence of the checkouts
     * @param UserRepository $users Persistence of the accounts
     * @param BillingGateway|null $gateway Payment provider, or null when billing is disabled
     * @param array $config Values of config/billing.php
     */
    public function __construct(
        private VipSubscriptionRepository $subscriptions,
        private UserRepository $users,
        private ?BillingGateway $gateway,
        private array $config
    ) {}

    /**
     * Build the manager from the environment; the optional arguments keep it testable.
     */
    public static function fromConfig(
        ?VipSubscriptionRepository $subscriptions = null,
        ?UserRepository $users = null,
        ?BillingGateway $gateway = null,
        ?array $config = null
    ): self {
        return new self(
            $subscriptions ?? new VipSubscriptionRepository(Database::connection()),
            $users ?? new UserRepository(Database::connection()),
            $gateway ?? BillingGatewayFactory::fromConfig(),
            $config ?? BillingGatewayFactory::config()
        );
    }

    /**
     * Price of one VIP period, in the smallest currency unit.
     */
    public function amount(): int
    {
        return (int) $this->config['amount'];
    }

    /**
     * Currency of the charge, as configured.
     */
    public function currency(): string
    {
        return (string) $this->config['currency'];
    }

    /**
     * Days of VIP granted by a single paid charge.
     */
    public function durationDays(): int
    {
        return (int) $this->config['duration_days'];
    }

    /**
     * Whether a payment provider is configured and ready to charge.
     */
    public function isAvailable(): bool
    {
        return $this->gateway !== null;
    }

    /**
     * Create a PIX charge for the user and persist the pending checkout.
     * @param User $user Buyer
     */
    public function startCheckout(User $user): VipSubscription
    {
        if ($this->gateway === null) {
            throw new HttpException('The payment provider is not configured.', 503);
        }

        $payment = $this->gateway->createPixPayment(
            $this->amount(),
            $this->currency(),
            'Assinatura VIP',
            ['user_id' => (string) $user->id, 'email' => $user->email]
        );

        return $this->subscriptions->create($user->id, $this->amount(), $this->currency(), 'mercadopago', $payment);
    }

    /**
     * Apply a payment confirmed by the provider: mark the charge as paid and extend the VIP window
     * of the buyer. Idempotent, so a webhook delivered more than once only applies it once.
     * @param string $provider Payment provider that issued the charge
     * @param string $providerId Identifier of the charge in the provider
     * @return User|null Updated buyer, or null when the charge is unknown or already applied
     */
    public function confirmPayment(string $provider, string $providerId): ?User
    {
        $subscription = $this->subscriptions->findByProviderId($provider, $providerId);

        if ($subscription === null || $subscription->isPaid()) {
            return null;
        }

        $user = $this->users->findById($subscription->userId);

        if ($user === null) {
            return null;
        }

        $now = time();
        // An active window is extended from its end; otherwise the new period starts now.
        $base = $user->vipExpiresAt !== null && strtotime($user->vipExpiresAt) > $now
            ? (int) strtotime($user->vipExpiresAt)
            : $now;

        $vipExpiresAt = date('Y-m-d H:i:s', $base + $this->durationDays() * 86400);

        // The guarded update decides the winner when the same charge arrives twice.
        if (!$this->subscriptions->claimPaid($subscription->id, date('Y-m-d H:i:s', $now), $vipExpiresAt)) {
            return null;
        }

        return $this->users->setVipExpiry($user->id, $vipExpiresAt);
    }

    /**
     * VIP state of a user, shaped for the response envelope.
     * @param User $user Account to report
     */
    public function status(User $user): array
    {
        return [
            'is_vip' => $user->isVip(),
            'vip_expires_at' => $user->vipExpiresAt,
            'price' => [
                'amount' => $this->amount(),
                'currency' => strtoupper($this->currency()),
            ],
            'duration_days' => $this->durationDays(),
            'available' => $this->isAvailable(),
        ];
    }

    /**
     * Resolve one of the user's checkouts, so the client can poll its status without seeing foreign rows.
     * @param User $user Owner of the checkout
     * @param int $id Primary key of the checkout
     */
    public function subscriptionFor(User $user, int $id): VipSubscription
    {
        $subscription = $this->subscriptions->findById($id);

        if ($subscription === null || $subscription->userId !== $user->id) {
            throw new NotFoundException('Subscription not found.');
        }

        return $subscription;
    }
}
