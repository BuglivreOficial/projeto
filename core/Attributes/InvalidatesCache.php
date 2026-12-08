<?php
namespace Core\Attributes;

use Attribute;

/**
 * Marks a mutating action (an admin write) whose success must drop the cached catalog responses.
 * The Dispatcher reads it and bumps the response-cache generation once the action returns.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class InvalidatesCache {}
