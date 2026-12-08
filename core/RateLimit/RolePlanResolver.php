<?php
namespace Core\RateLimit;

use Core\Security\AuthenticatedUser;

/**
 * Default, dependency-free plan resolver based only on the token role:
 * guests are "guest", admins/moderators are "admin" and everyone else is "free".
 */
final class RolePlanResolver implements PlanResolverInterface
{
    /**
     * @param string $default Plan assigned to authenticated non-admin users
     * @param string $admin Plan assigned to admin/moderator roles
     * @param string[] $adminRoles Roles considered administrative
     */
    public function __construct(
        private string $default = 'free',
        private string $admin = 'admin',
        private array $adminRoles = ['admin', 'moderador']
    ) {}

    public function resolve(?AuthenticatedUser $user): string
    {
        if ($user === null) {
            return 'guest';
        }

        return in_array($user->role, $this->adminRoles, true) ? $this->admin : $this->default;
    }
}
