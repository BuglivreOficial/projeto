<?php
namespace Core\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD | Attribute::TARGET_CLASS)]
class RateLimit {
    public function __construct(
        public int $maxAttempts = 60,
        public int $window = 60
    ) {}
}
