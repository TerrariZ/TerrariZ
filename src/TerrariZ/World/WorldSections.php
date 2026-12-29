<?php

declare(strict_types=1);

namespace TerrariZ\World;

final class WorldSections
{
    public function __construct(
        public readonly array $chests,
        public readonly array $signs,
        public readonly array $npcs,
        public readonly array $mobs,
        public readonly array $shimmeredNPCs,
        public readonly array $tileEntities,
        public readonly array $pressurePlates,
        public readonly array $npcHousing,
        public readonly array $bestiary,
        public readonly array $creativePowers,
        public readonly array $footer
    ) {}

    public function getChestAt(
        int $x,
        int $y
    ): ?array {
        foreach ($this->chests as $chest) {
            if (
                $chest['x'] === $x
                && $chest['y'] === $y
            ) {
                return $chest;
            }
        }

        return null;
    }

    public function getSignAt(
        int $x,
        int $y
    ): ?array {
        foreach ($this->signs as $sign) {
            if (
                $sign['x'] === $x
                && $sign['y'] === $y
            ) {
                return $sign;
            }
        }

        return null;
    }

    public function getChestCount(): int
    {
        return count($this->chests);
    }

    public function getNPCCount(): int
    {
        return count($this->npcs);
    }

    public function getTileEntityCount(): int
    {
        return count($this->tileEntities);
    }
}
