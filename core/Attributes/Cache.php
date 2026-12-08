<?php
namespace Core\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
class Cache {
    public function __construct(
        public int $ttl = 300
    ) {}
}
