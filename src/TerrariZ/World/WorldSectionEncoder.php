<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

final class WorldSectionEncoder
{
    public const SECTION_WIDTH = 200;
    public const SECTION_HEIGHT = 150;

    public static function encode(
        World $world,
        int $x,
        int $y,
        int $width = self::SECTION_WIDTH,
        int $height = self::SECTION_HEIGHT
    ): string {

        if (
            $x < 0
            || $y < 0
            || $width <= 0
            || $height <= 0
            || $width > self::SECTION_WIDTH
            || $height > self::SECTION_HEIGHT
            || $x + $width > $world->metadata->width
            || $y + $height > $world->metadata->height
        ) {
            throw new RuntimeException(
                'Invalid world section boundaries.'
            );
        }

        // Section header.
        $payload = pack(
            'VVvv',
            $x,
            $y,
            $width,
            $height
        );

        // Tile data.
        $payload .= self::encodeTiles(
            $world,
            $x,
            $y,
            $width,
            $height
        );

        // Chests.
        $payload .= self::encodeObjects(
            $world->sections->chests,
            'name',
            $x,
            $y,
            $width,
            $height
        );

        // Signs.
        $payload .= self::encodeObjects(
            $world->sections->signs,
            'text',
            $x,
            $y,
            $width,
            $height
        );

        // Tile entities.
        $payload .= self::encodeTileEntities(
            $world,
            $x,
            $y,
            $width,
            $height
        );

        // Compress the complete section.
        $compressed = gzdeflate($payload, 6);

        if ($compressed === false) {
            throw new RuntimeException(
                'Failed to compress world section.'
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE === true) {
    echo "[SECTION] Encoded section {$x}, {$y}"
        . " | Raw: " . strlen($payload)
        . " bytes"
        . " | Compressed: " . strlen($compressed)
        . " bytes"
        . PHP_EOL;
}
        return $compressed;
    }

    /*
    |--------------------------------------------------------------------------
    | Tile Encoding
    |--------------------------------------------------------------------------
    */

    private static function encodeTiles(
        World $world,
        int $x,
        int $y,
        int $width,
        int $height
    ): string {

        $rows = array_fill(0, $height, '');

        for ($tileX = $x; $tileX < $x + $width; $tileX++) {

            $filled = 0;

            foreach (
                $world->tiles->getEncodedColumnRuns($tileX)
                as $run
            ) {

                if ($run['y'] >= $y + $height) {
                    break;
                }

                $start = max(
                    $run['y'],
                    $y
                );

                $end = min(
                    $run['y'] + $run['length'],
                    $y + $height
                );

                for ($tileY = $start; $tileY < $end; $tileY++) {

                    $rows[$tileY - $y] .= $run['data'];

                    $filled++;
                }
            }

            if ($filled !== $height) {
                throw new RuntimeException(
                    "Incomplete tile column {$tileX}."
                );
            }
        }

        return implode('', $rows);
    }

    /*
    |--------------------------------------------------------------------------
    | Chest and Sign Encoding
    |--------------------------------------------------------------------------
    */

    private static function encodeObjects(
        array $objects,
        string $textKey,
        int $x,
        int $y,
        int $width,
        int $height
    ): string {

        $count = 0;
        $payload = '';

        foreach ($objects as $object) {

            if (!self::contains(
                $object['x'],
                $object['y'],
                $x,
                $y,
                $width,
                $height
            )) {
                continue;
            }

            $payload .= pack(
                'vvv',
                $object['id'],
                $object['x'],
                $object['y']
            );

            $payload .= self::encodeString(
                $object[$textKey]
            );

            $count++;
        }

        return pack('v', $count) . $payload;
    }

    /*
    |--------------------------------------------------------------------------
    | Tile Entity Encoding
    |--------------------------------------------------------------------------
    */

    private static function encodeTileEntities(
        World $world,
        int $x,
        int $y,
        int $width,
        int $height
    ): string {

        $count = 0;
        $payload = '';

        foreach ($world->sections->tileEntities as $entity) {

            if (!self::contains(
                $entity['x'],
                $entity['y'],
                $x,
                $y,
                $width,
                $height
            )) {
                continue;
            }

            if (empty($entity['raw'])) {
                throw new RuntimeException(
                    'Tile entity encoding is not implemented.'
                );
            }

            $payload .= $entity['raw'];

            $count++;
        }

        return pack('v', $count) . $payload;
    }

    /*
    |--------------------------------------------------------------------------
    | Utilities
    |--------------------------------------------------------------------------
    */

    private static function contains(
        int $tileX,
        int $tileY,
        int $x,
        int $y,
        int $width,
        int $height
    ): bool {
        return $tileX >= $x
            && $tileX < $x + $width
            && $tileY >= $y
            && $tileY < $y + $height;
    }

    private static function encodeString(
        string $value
    ): string {

        $length = strlen($value);
        $payload = '';

        while ($length >= 128) {

            $payload .= chr(
                ($length & 0x7F) | 0x80
            );

            $length >>= 7;
        }

        return $payload
            . chr($length)
            . $value;
    }
}