<?php

declare(strict_types=1);

namespace TerrariZ\World;

final class WorldMetadata
{
    public function __construct(
        public readonly string $name,
        public readonly string $seed,
        public readonly int $generatorVersion,
        public readonly string $guid,
        public readonly int $worldId,
        public readonly array $worldBounds,
        public readonly int $height,
        public readonly int $width,
        public readonly int $gameMode,
        public readonly array $specialWorldFlags,
        public readonly ?int $creationTime,
        public readonly ?int $lastPlayed,
        public readonly int $moonType,
        public readonly array $treeX,
        public readonly array $treeStyles,
        public readonly array $caveBackX,
        public readonly array $caveBackStyles,
        public readonly int $iceBackStyle,
        public readonly int $jungleBackStyle,
        public readonly int $hellBackStyle,
        public readonly int $spawnX,
        public readonly int $spawnY,
        public readonly float $groundLevel,
        public readonly float $rockLevel,
        public readonly array $worldState
    ) {}

    public function getGameModeName(): string
    {
        return match ($this->gameMode) {
            0 => 'Classic',
            1 => 'Expert',
            2 => 'Master',
            3 => 'Journey',
            default => 'Unknown',
        };
    }
}