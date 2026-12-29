<?php

declare(strict_types=1);

namespace TerrariZ\World;

final class WorldTile
{
    public const LIQUID_NONE = 0;
    public const LIQUID_WATER = 1;
    public const LIQUID_LAVA = 2;
    public const LIQUID_HONEY = 3;
    public const LIQUID_SHIMMER = 4;

    public const WIRE_RED = 1;
    public const WIRE_BLUE = 2;
    public const WIRE_GREEN = 4;
    public const WIRE_YELLOW = 8;

    public function __construct(
        public readonly ?int $tileType,
        public readonly int $wallType,
        public readonly ?int $frameX,
        public readonly ?int $frameY,
        public readonly int $tileColor,
        public readonly int $wallColor,
        public readonly int $liquidType,
        public readonly int $liquidAmount,
        public readonly int $shape,
        public readonly int $wireMask,
        public readonly bool $actuator,
        public readonly bool $inactive,
        public readonly bool $invisibleBlock,
        public readonly bool $invisibleWall,
        public readonly bool $fullBrightBlock,
        public readonly bool $fullBrightWall
    ) {}

    public function isActive(): bool
    {
        return $this->tileType !== null;
    }

    public function hasWall(): bool
    {
        return $this->wallType !== 0;
    }

    public function hasLiquid(): bool
    {
        return $this->liquidAmount > 0;
    }

    public function hasWire(int $wire): bool
    {
        return ($this->wireMask & $wire) === $wire;
    }

    public function getLiquidName(): string
    {
        return match ($this->liquidType) {
            self::LIQUID_NONE => 'None',
            self::LIQUID_WATER => 'Water',
            self::LIQUID_LAVA => 'Lava',
            self::LIQUID_HONEY => 'Honey',
            self::LIQUID_SHIMMER => 'Shimmer',
            default => 'Unknown',
        };
    }

    public function isHalfBlock(): bool
    {
        return $this->shape === 1;
    }

    public function isSloped(): bool
    {
        return $this->shape >= 2
            && $this->shape <= 5;
    }
}
