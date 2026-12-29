<?php

declare(strict_types=1);

namespace TerrariZ\Event;

use Attribute;

#[Attribute(Attribute::TARGET_METHOD)]
final class EventHandler
{
    public function __construct(
        public readonly EventPriority $priority = EventPriority::NORMAL,
        public readonly bool $ignoreCancelled = true
    ) {}
}
