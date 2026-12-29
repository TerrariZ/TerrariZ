<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

/**
 * Edits one uncompressed tile record, preserving unrelated layers.
 *
 * The record contains the tile headers and payload, but no RLE suffix.
 * Framed objects and nonzero placement styles require separate handlers.
 */
final class WorldTileRecordEditor
{
    // Conservative wall ID limit for the initial compatibility pass.
    // Expand this after validating the exact protocol 329 wall ID table.
    public const MAX_WALL_TYPE = 366;

    public static function editBlock(
        string $record,
        array $frameImportant,
        ?int $type,
        int $style = 0,
        bool $replace = false
    ): ?string {
        $tile = self::decode($record, $frameImportant);

        if ($tile === null) {
            return null;
        }

        $oldType = $tile['type'];

        // Do not edit furniture or other objects that require frame data.
        if ($oldType !== null && self::isFramed($oldType, $frameImportant)) {
            return null;
        }

        // Actuated blocks require additional gameplay synchronization.
        if (($tile['h3'] & 0x06) !== 0) {
            return null;
        }

        if ($type === null) {
            if ($oldType === null) {
                return $record;
            }
        } else {
            if (
                $style !== 0
                || $type < 0
                || $type > 65535
                || !array_key_exists($type, $frameImportant)
                || self::isFramed($type, $frameImportant)
            ) {
                return null;
            }

            if ($oldType === $type) {
                return $record;
            }

            if ($replace && $oldType === null) {
                return null;
            }

            if (!$replace && $oldType !== null) {
                return null;
            }

            // Replacing shaped, painted or coated blocks needs
            // a dedicated compatibility check rather than guessing.
            if (
                $replace
                && (
                    ($tile['h2'] & 0x70) !== 0
                    || $tile['blockPaint'] !== ''
                    || ($tile['h4'] & 0x0A) !== 0
                )
            ) {
                return null;
            }
        }

        $tile['type'] = $type;
        $tile['frame'] = '';
        $tile['blockPaint'] = '';

        // Clear block-specific shape and coating flags.
        // Wall coatings, wiring and liquid flags remain untouched.
        $tile['h2'] &= ~0x70;
        $tile['h3'] &= ~0x04;
        $tile['h4'] &= ~0x0A;

        return self::encode($tile);
    }

    public static function editWall(
        string $record,
        array $frameImportant,
        ?int $type,
        bool $replace = false
    ): ?string {
        $tile = self::decode($record, $frameImportant);

        if ($tile === null) {
            return null;
        }

        $oldWall = $tile['wall'];

        if ($type === null) {
            if ($oldWall === null) {
                return $record;
            }
        } else {
            if ($type < 1 || $type > self::MAX_WALL_TYPE) {
                return null;
            }

            if ($oldWall === $type) {
                return $record;
            }

            if ($replace && $oldWall === null) {
                return null;
            }

            if (!$replace && $oldWall !== null) {
                return null;
            }

            if (
                $replace
                && (
                    $tile['wallPaint'] !== ''
                    || ($tile['h4'] & 0x14) !== 0
                )
            ) {
                return null;
            }
        }

        $tile['wall'] = $type;
        $tile['wallPaint'] = '';

        // Clear wall-specific coatings; keep the block's coatings.
        $tile['h4'] &= ~0x14;

        return self::encode($tile);
    }

    private static function isFramed(
        int $type,
        array $frameImportant
    ): bool {
        // Unknown tile IDs are not safe to edit.
        return !array_key_exists($type, $frameImportant)
            || (bool) $frameImportant[$type];
    }

    /*
    |--------------------------------------------------------------------------
    | Single tile record decoding
    |--------------------------------------------------------------------------
    */

    private static function decode(
        string $record,
        array $frameImportant
    ): ?array {
        $offset = 0;

        try {
            $h1 = self::readByte($record, $offset);

            // These records must not include a run-length suffix.
            if (($h1 & 0xC0) !== 0) {
                return null;
            }

            $h2 = ($h1 & 1) !== 0
                ? self::readByte($record, $offset)
                : 0;

            $h3 = ($h2 & 1) !== 0
                ? self::readByte($record, $offset)
                : 0;

            $h4 = ($h3 & 1) !== 0
                ? self::readByte($record, $offset)
                : 0;

            // Preserve unknown records by refusing to edit them.
            if (($h2 & 0x80) !== 0 || ($h4 & ~0x1E) !== 0) {
                return null;
            }

            if (
                (($h1 & 0x02) === 0 && ($h1 & 0x20) !== 0)
                || (($h1 & 0x02) === 0 && ($h3 & 0x08) !== 0)
                || (($h1 & 0x04) === 0 && ($h3 & 0x50) !== 0)
            ) {
                return null;
            }

            $type = null;
            $frame = '';
            $blockPaint = '';

            if (($h1 & 0x02) !== 0) {
                $type = self::readByte($record, $offset);

                if (($h1 & 0x20) !== 0) {
                    $type |= self::readByte($record, $offset) << 8;
                }

                if (!array_key_exists($type, $frameImportant)) {
                    return null;
                }

                if (self::isFramed($type, $frameImportant)) {
                    $frame = self::readBytes($record, $offset, 4);
                }

                if (($h3 & 0x08) !== 0) {
                    $blockPaint = self::readBytes($record, $offset, 1);
                }
            }

            $wall = null;
            $wallPaint = '';

            if (($h1 & 0x04) !== 0) {
                $wall = self::readByte($record, $offset);

                if (($h3 & 0x10) !== 0) {
                    $wallPaint = self::readBytes($record, $offset, 1);
                }
            }

            $liquid = '';

            if (($h1 & 0x18) !== 0) {
                $liquid = self::readBytes($record, $offset, 1);
            }

            // Extended wall ID is stored after the liquid byte.
            if ($wall !== null && ($h3 & 0x40) !== 0) {
                $wall |= self::readByte($record, $offset) << 8;
            }

            if ($offset !== strlen($record)) {
                return null;
            }

            return [
                'h1' => $h1,
                'h2' => $h2,
                'h3' => $h3,
                'h4' => $h4,
                'type' => $type,
                'frame' => $frame,
                'blockPaint' => $blockPaint,
                'wall' => $wall,
                'wallPaint' => $wallPaint,
                'liquid' => $liquid,
            ];
        } catch (RuntimeException) {
            return null;
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Single tile record encoding
    |--------------------------------------------------------------------------
    */

    private static function encode(array $tile): string
    {
        // Keep unrelated header bits and rebuild all field-presence bits.
        $h1 = $tile['h1'] & 0x18;
        $h2 = $tile['h2'] & ~0x01;
        $h3 = $tile['h3'] & ~(0x01 | 0x08 | 0x10 | 0x40);
        $h4 = $tile['h4'];

        $data = '';

        if ($tile['type'] !== null) {
            $type = $tile['type'];

            $h1 |= 0x02;
            $data .= chr($type & 0xFF);

            if ($type > 255) {
                $h1 |= 0x20;
                $data .= chr(($type >> 8) & 0xFF);
            }

            $data .= $tile['frame'];

            if ($tile['blockPaint'] !== '') {
                $h3 |= 0x08;
                $data .= $tile['blockPaint'];
            }
        }

        if ($tile['wall'] !== null) {
            $h1 |= 0x04;
            $data .= chr($tile['wall'] & 0xFF);

            if ($tile['wallPaint'] !== '') {
                $h3 |= 0x10;
                $data .= $tile['wallPaint'];
            }
        }

        $data .= $tile['liquid'];

        if ($tile['wall'] !== null && $tile['wall'] > 255) {
            $h3 |= 0x40;
            $data .= chr(($tile['wall'] >> 8) & 0xFF);
        }

        $headers = '';

        if ($h4 !== 0) {
            $h3 |= 1;
            $headers = chr($h4);
        }

        if ($h3 !== 0) {
            $h2 |= 1;
            $headers = chr($h3) . $headers;
        }

        if ($h2 !== 0) {
            $h1 |= 1;
            $headers = chr($h2) . $headers;
        }

        return chr($h1) . $headers . $data;
    }

    private static function readByte(
        string $record,
        int &$offset
    ): int {
        return ord(self::readBytes($record, $offset, 1));
    }

    private static function readBytes(
        string $record,
        int &$offset,
        int $length
    ): string {
        if ($offset + $length > strlen($record)) {
            throw new RuntimeException('Incomplete tile record.');
        }

        $value = substr($record, $offset, $length);
        $offset += $length;

        return $value;
    }
}
