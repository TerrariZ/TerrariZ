<?php

declare(strict_types=1);

namespace TerrariZ\Item;

final class ItemEntity
{
    public function __construct(
        public readonly int $id,
        public readonly int $netId,
        public readonly int $stack,
        public readonly int $prefix,
        public readonly float $x,
        public readonly float $y
    ) {}
}
