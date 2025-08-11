<?php

declare(strict_types=1);

namespace Rephp\Core\Attribute;

use Attribute;

/**
 * Attribute to mark methods as event handlers
 */
#[Attribute(Attribute::TARGET_METHOD)]
class EventHandler
{
    public function __construct(
        public readonly string $event,
        public readonly array $options = []
    ) {
    }
}