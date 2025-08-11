<?php

declare(strict_types=1);

namespace Rephp\Core\Attributes;

use Attribute;

/**
 * Attribute to mark methods as event handlers
 */
#[Attribute(Attribute::TARGET_METHOD)]
class EventHandler
{
    public function __construct(
        public readonly ?string $eventName = null,
        public readonly bool $preventDefault = false,
        public readonly bool $stopPropagation = false
    ) {
    }
}