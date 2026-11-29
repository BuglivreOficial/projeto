<?php
namespace Core\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
class Auth
{
    /**
     * @param string[] $roles Roles allowed to reach the route; empty means any authenticated user
     */
    public function __construct(public readonly array $roles = []) {}
}
