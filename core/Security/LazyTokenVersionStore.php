<?php
namespace Core\Security;

use Closure;

/**
 * Defers building the real store (and therefore opening the database connection)
 * until a token version is actually requested. Public routes never pay for it.
 */
final class LazyTokenVersionStore implements TokenVersionStore
{
    private ?TokenVersionStore $store = null;

    /**
     * @param Closure():TokenVersionStore $factory Builds the store on first use
     */
    public function __construct(private Closure $factory) {}

    public function versionOf(int $userId): ?int
    {
        return $this->resolve()->versionOf($userId);
    }

    public function bump(int $userId): void
    {
        $this->resolve()->bump($userId);
    }

    /**
     * Build the store once and reuse it for the rest of the request.
     */
    private function resolve(): TokenVersionStore
    {
        return $this->store ??= ($this->factory)();
    }
}
