<?php
namespace Core\Security;

/**
 * Per-user token generation counter, backed by persistent storage.
 */
interface TokenVersionStore
{
    /**
     * Current token version of a user, or null when the user does not exist.
     * @param int $userId Primary key of the user
     */
    public function versionOf(int $userId): ?int;

    /**
     * Increment the token version, invalidating every token issued before the change.
     * @param int $userId Primary key of the user
     */
    public function bump(int $userId): void;
}
