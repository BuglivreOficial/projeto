<?php
namespace Core\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
class Router {
    public function __construct(
        public string $path,
        public array $methods = ['GET']
    ) {}
}
