<?php

declare(strict_types=1);

namespace TerrariZ\World;

/**
 * Basic material drops for supported terrain. This is deliberately not a
 * complete game loot registry; special trees and rubble loot are separate.
 */
final class TerrainDropTable
{
    public static function block(?int $tileType): ?int
    {
        return match ($tileType) {
            0, 2, 23, 109, 199 => 2,
            1 => 3,
            59, 60, 70 => 176,
            default => null,
        };
    }

    public static function tree(WorldTileStorage $tiles, int $x, int $y, int $type): ?int
    {
        // Find the supporting soil before removing the trunk.
        $soil = null;
        for ($dy = 1; $dy <= 80 && $tiles->isInBounds($x, $y + $dy); $dy++) {
            $below = $tiles->getTile($x, $y + $dy)->tileType;
            if ($below !== $type) {
                $soil = $below;
                break;
            }
        }

        return match ($type) {
            5 => match ($soil) {
                23 => 619,
                60 => 620,
                109 => 621,
                199 => 911,
                147 => 2503,
                70 => 183,
                default => 9,
            },
            72 => 183,
            323 => match ($soil) {
                112 => 619,
                116 => 621,
                234 => 911,
                default => 2504,
            },
            634 => 5215,
            default => null,
        };
    }

    public static function supportsDrop(int $netId): bool
    {
        return in_array($netId, [2, 3, 9, 176, 183, 619, 620, 621, 911,
            2503, 2504, 5215], true);
    }
}
