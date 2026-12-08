<?php
namespace Core\RateLimit;

use Core\Security\AuthenticatedUser;

/**
 * Maps the caller to a plan ("guest", "free", "pro", "admin"), so routes can set different
 * limits per plan (e.g. #[RateLimit(maxAttempts: 60, plans: ['pro' => 600])]).
 */
interface PlanResolverInterface
{
    public function resolve(?AuthenticatedUser $user): string;
}
