<?php
namespace Tests\Support;

use Core\Security\TokenVersionStore;

/**
 * In-memory stand-in for a persistent token version source of truth.
 */
final class FakeTokenVersionStore implements TokenVersionStore
{
    /** @var array<int, int> */
    public array $versions = [];

    public function versionOf(int $userId): ?int
    {
        return $this->versions[$userId] ?? null;
    }

    public function bump(int $userId): void
    {
        $this->versions[$userId] = ($this->versions[$userId] ?? 0) + 1;
    }
}
