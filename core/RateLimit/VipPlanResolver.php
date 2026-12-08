<?php
namespace Core\RateLimit;

use Closure;
use Core\Security\AuthenticatedUser;

/**
 * Plan resolver that distinguishes VIP subscribers ("pro") from regular users ("free") and
 * admins ("admin").
 *
 * The VIP status is not part of the token, so it is fetched lazily through the injected
 * callback. The middleware only invokes the resolver when the matched route declares plan
 * overrides, so this lookup never happens on routes without per-plan limits.
 */
final class VipPlanResolver implements PlanResolverInterface
{
    /**
     * @param Closure(int): bool $isVip Lazy predicate telling whether a user id is currently VIP
     * @param string $vipPlan Plan assigned to VIP subscribers
     * @param string $adminPlan Plan assigned to admin/moderator roles
     * @param string[] $adminRoles Roles considered administrative
     */
    public function __construct(
        private Closure $isVip,
        private string $vipPlan = 'pro',
        private string $adminPlan = 'admin',
        private array $adminRoles = ['admin', 'moderador']
    ) {}

    public function resolve(?AuthenticatedUser $user): string
    {
        if ($user === null) {
            return 'guest';
        }

        if (in_array($user->role, $this->adminRoles, true)) {
            return $this->adminPlan;
        }

        return ($this->isVip)($user->id) ? $this->vipPlan : 'free';
    }
}
