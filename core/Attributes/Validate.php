<?php
namespace Core\Attributes;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
class Validate {
    /**
     * @param string $dto Class declaring the validation attributes on its properties
     */
    public function __construct(public string $dto) {}
}
