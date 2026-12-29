<?php

declare(strict_types=1);

namespace TerrariZ\Event;

interface Cancellable
{
    public function isCancelled(): bool;
    public function setCancelled(bool $cancelled = true): void;
}
