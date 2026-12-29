<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

final class WorldSectionPlanner
{
    public const SECTION_WIDTH = 200;
    public const SECTION_HEIGHT = 150;

    public const SPAWN_RADIUS_X = 2;
    public const SPAWN_RADIUS_Y = 1;

    // ==============================
    // Section Coordinates
    // ==============================

    public static function getSectionX(int $tileX): int
    {
        return intdiv(
            $tileX,
            self::SECTION_WIDTH
        );
    }

    public static function getSectionY(int $tileY): int
    {
        return intdiv(
            $tileY,
            self::SECTION_HEIGHT
        );
    }

    public static function getSectionCountX(
        World $world
    ): int {
        return intdiv(
            $world->getWidth() + self::SECTION_WIDTH - 1,
            self::SECTION_WIDTH
        );
    }

    public static function getSectionCountY(
        World $world
    ): int {
        return intdiv(
            $world->getHeight() + self::SECTION_HEIGHT - 1,
            self::SECTION_HEIGHT
        );
    }

    // ==============================
    // Essential Section Planning
    // ==============================

    public static function plan(
        World $world,
        int $playerSpawnX,
        int $playerSpawnY,
        array $portalPositions = []
    ): array {

        $sections = [];

        $worldSpawnX = $world->getSpawnX();
        $worldSpawnY = $world->getSpawnY();

        if (!$world->tiles->isInBounds(
            $worldSpawnX,
            $worldSpawnY
        )) {
            throw new RuntimeException(
                'Invalid world spawn coordinates.'
            );
        }

        // Always include the default world spawn.
        self::addArea(
            $world,
            $sections,
            $worldSpawnX,
            $worldSpawnY,
            self::SPAWN_RADIUS_X,
            self::SPAWN_RADIUS_Y
        );

        // Include the player's selected spawn,
        // if one is present and within the world.
        if (
            $playerSpawnX !== -1
            && $playerSpawnY !== -1
            && $world->tiles->isInBounds(
                $playerSpawnX,
                $playerSpawnY
            )
        ) {

            self::addArea(
                $world,
                $sections,
                $playerSpawnX,
                $playerSpawnY,
                self::SPAWN_RADIUS_X,
                self::SPAWN_RADIUS_Y
            );
        }

        // Team-based spawn points.
        $state = $world->metadata->worldState;

        if ($state['teamBasedSpawnsSeed'] ?? false) {

            foreach ($state['teamSpawns'] ?? [] as $spawn) {

                self::addArea(
                    $world,
                    $sections,
                    $spawn['x'],
                    $spawn['y'],
                    self::SPAWN_RADIUS_X,
                    self::SPAWN_RADIUS_Y
                );
            }
        }

        // Active portal positions, supplied by a
        // future portal/projectile management system.
        foreach ($portalPositions as $portal) {

            self::addArea(
                $world,
                $sections,
                $portal['x'],
                $portal['y'],
                1,
                1
            );
        }

        return array_values($sections);
    }

    // ==============================
    // Section Area Selection
    // ==============================

    private static function addArea(
        World $world,
        array &$sections,
        int $tileX,
        int $tileY,
        int $radiusX,
        int $radiusY
    ): void {

        if (!$world->tiles->isInBounds($tileX, $tileY)) {
            return;
        }

        $centerX = self::getSectionX($tileX);
        $centerY = self::getSectionY($tileY);

        $maxX = self::getSectionCountX($world) - 1;
        $maxY = self::getSectionCountY($world) - 1;

        $startX = max(0, $centerX - $radiusX);
        $endX = min($maxX, $centerX + $radiusX);

        $startY = max(0, $centerY - $radiusY);
        $endY = min($maxY, $centerY + $radiusY);

        for ($sectionX = $startX; $sectionX <= $endX; $sectionX++) {

            for ($sectionY = $startY; $sectionY <= $endY; $sectionY++) {

                $key = "{$sectionX}:{$sectionY}";

                // Prevent duplicate section requests.
                if (isset($sections[$key])) {
                    continue;
                }

                $x = $sectionX * self::SECTION_WIDTH;
                $y = $sectionY * self::SECTION_HEIGHT;

                $sections[$key] = [
                    'sectionX' => $sectionX,
                    'sectionY' => $sectionY,
                    'x' => $x,
                    'y' => $y,

                    'width' => min(
                        self::SECTION_WIDTH,
                        $world->getWidth() - $x
                    ),

                    'height' => min(
                        self::SECTION_HEIGHT,
                        $world->getHeight() - $y
                    ),
                ];
            }
        }
    }
}
