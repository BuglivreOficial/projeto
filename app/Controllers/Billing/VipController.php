<?php
namespace App\Controllers\Billing;

use App\Models\User;
use App\Repositories\UserRepository;
use App\Services\VipManager;
use Core\Attributes\Auth;
use Core\Attributes\RateLimit;
use Core\Attributes\Router;
use Core\Database\Database;
use Core\Exceptions\NotFoundException;
use Core\Http\Response;
use Core\Security\AuthenticatedUser;

/**
 * VIP subscription for the authenticated user: start a PIX checkout and poll the charge status.
 * The subscription is only granted once the provider webhook confirms the payment.
 */
final class VipController
{
    private VipManager $vip;
    private UserRepository $users;

    /**
     * Dependencies default to the real ones; the optional arguments keep the controller testable.
     */
    public function __construct(?VipManager $vip = null, ?UserRepository $users = null)
    {
        $this->vip = $vip ?? VipManager::fromConfig();
        $this->users = $users ?? new UserRepository(Database::connection());
    }

    #[Router('/vip', methods: ['GET'])]
    #[Auth]
    public function show(AuthenticatedUser $user): Response
    {
        return Response::json($this->vip->status($this->account($user)));
    }

    #[Router('/vip/checkout', methods: ['POST'])]
    #[Auth]
    #[RateLimit(maxAttempts: 10, window: 60)]
    public function checkout(AuthenticatedUser $user): Response
    {
        $subscription = $this->vip->startCheckout($this->account($user));

        return Response::json($subscription->toArray(), 201, 'VIP checkout created.');
    }

    #[Router('/vip/subscriptions/{id}', methods: ['GET'])]
    #[Auth]
    public function subscription(AuthenticatedUser $user, string $id): Response
    {
        if (!ctype_digit($id)) {
            throw new NotFoundException('Subscription not found.');
        }

        return Response::json($this->vip->subscriptionFor($this->account($user), (int) $id)->toArray());
    }

    /**
     * Load the authenticated account; the token carries the id, so a missing row is unexpected.
     */
    private function account(AuthenticatedUser $user): User
    {
        $account = $this->users->findById($user->id);

        if ($account === null) {
            throw new NotFoundException('User not found.');
        }

        return $account;
    }
}
