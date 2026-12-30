<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;
use TerrariZ\Server\ServerConfig;

final class WorldTileReader
{
    // Maximum encoded record: 4 header + 2 type + 4 frame +
    // 1 tile paint + 1 wall + 1 wall paint + 1 liquid +
    // 1 extended wall + 2 RLE bytes.
    private const MAX_RUN_BYTES = 17;

    public static function read(
        WorldFileReader $reader,
        WorldFileHeader $header,
        WorldMetadata $metadata
    ): WorldTileStorage {

        if ($header->version !== 329) {
            throw new RuntimeException(
                "Unsupported tile format: {$header->version}"
            );
        }

        $sections = $header->sectionPointers;

        if (!isset($sections[1], $sections[2])) {
            throw new RuntimeException(
                'World tile section pointers are missing.'
            );
        }

        $sectionStart = $sections[1];
        $sectionEnd = $sections[2];

        $width = $metadata->width;
        $height = $metadata->height;

        $sectionLength = $sectionEnd - $sectionStart;

        if (
            $sectionStart < 0
            || $sectionEnd > $reader->getLength()
            || $sectionLength <= 0
            || $width <= 0
            || $height <= 0
            || $width > $sectionLength
        ) {
            throw new RuntimeException(
                'Invalid world tile section or dimensions.'
            );
        }

        // Isolate the tile section so malformed tiles
        // cannot consume data from subsequent sections.
        $reader->seek($sectionStart);

        $tileData = $reader->readBytes($sectionLength);

        $tileReader = new WorldFileReader($tileData);

        // The direct scanner needs no per-field bounds check when an
        // entire maximum-sized record fits. Near the end, use the
        // original checked reader to reject truncated records safely.
        $offset = 0;
        $safeLimit = $sectionLength - self::MAX_RUN_BYTES;

        $columnOffsets = [];

        $totalTiles = 0;
        $activeTiles = 0;
        $wallTiles = 0;
        $liquidTiles = 0;
        $totalRuns = 0;
        $debug = ServerConfig::DEBUG_MODE === true;
        $frameImportant = $header->tileFrameImportant;
        $startedAt = hrtime(true);

        if ($debug) {
            echo "[WORLD] Initialising tile reader...\n";
            echo "[WORLD] Width: {$width}\n";
            echo "[WORLD] Height: {$height}\n";
            echo "[WORLD] Tile Section Start: {$sectionStart}\n";
            echo "[WORLD] Tile Section End: {$sectionEnd}\n";
            echo "[WORLD] Tile Section Size: {$sectionLength} bytes\n";
        }

        for ($x = 0; $x < $width; $x++) {
            $columnOffsets[$x] = $offset;
            $y = 0;

            while ($y < $height) {
                $tileOffset = $offset;
                try {
                    if ($offset > $safeLimit) {
                        // Checked fallback for the final few bytes.
                        $tileReader->seek($offset);
                        [$runLength, $active, $hasWall, $hasLiquid] = self::scanRun(
                            $tileReader,
                            $frameImportant
                        );
                        $offset = $tileReader->getOffset();
                    } else {
                        // Startup-only fast path: read directly from the
                        // existing tile section without allocating substrings
                        // or returning a temporary array per encoded run.
                        $header1 = ord($tileData[$offset++]);
                        $header2 = ($header1 & 0x01)
                            ? ord($tileData[$offset++])
                            : 0;
                        $header3 = ($header2 & 0x01)
                            ? ord($tileData[$offset++])
                            : 0;

                        if ($header3 & 0x01) {
                            ++$offset; // Fourth header.
                        }

                        $active = ($header1 & 0x02) !== 0;

                        if ($active) {
                            $tileType = ord($tileData[$offset++]);
                            if ($header1 & 0x20) {
                                $tileType |= ord($tileData[$offset++]) << 8;
                            }

                            if (!array_key_exists($tileType, $frameImportant)) {
                                throw new RuntimeException(
                                    "Unknown tile frame entry: {$tileType}"
                                );
                            }

                            if ($frameImportant[$tileType]) {
                                $offset += 4;
                            }

                            if ($header3 & 0x08) {
                                ++$offset; // Tile paint.
                            }
                        }

                        $wallType = 0;
                        if ($header1 & 0x04) {
                            $wallType = ord($tileData[$offset++]);

                            if ($header3 & 0x10) {
                                ++$offset; // Wall paint.
                            }
                        }

                        $hasLiquid = false;
                        if ($header1 & 0x18) {
                            $hasLiquid = ord($tileData[$offset++]) > 0;
                        }

                        if ($header3 & 0x40) {
                            $wallType |= ord($tileData[$offset++]) << 8;
                        }

                        $hasWall = $wallType !== 0;

                        $rleType = $header1 >> 6;
                        $additionalTiles = 0;

                        if ($rleType === 1) {
                            $additionalTiles = ord($tileData[$offset++]);
                        } elseif ($rleType >= 2) {
                            $additionalTiles = ord($tileData[$offset++]);
                            $additionalTiles |= ord($tileData[$offset++]) << 8;

                            if ($additionalTiles >= 32768) {
                                $additionalTiles -= 65536;
                                throw new RuntimeException(
                                    "Invalid tile RLE count: {$additionalTiles}"
                                );
                            }
                        }

                        $runLength = $additionalTiles + 1;
                    }

                    if ($runLength > $height - $y) {
                        throw new RuntimeException('Tile run exceeds column height.');
                    }
                } catch (RuntimeException $exception) {
                    $absoluteOffset = $sectionStart + $tileOffset;
                    throw new RuntimeException(
                        "Tile decoding failed at X={$x}, Y={$y}, "
                        . "file offset={$absoluteOffset}: "
                        . $exception->getMessage(),
                        0,
                        $exception
                    );
                }

                $totalRuns++;
                $totalTiles += $runLength;
                if ($active) {
                    $activeTiles += $runLength;
                }
                if ($hasWall) {
                    $wallTiles += $runLength;
                }
                if ($hasLiquid) {
                    $liquidTiles += $runLength;
                }
                $y += $runLength;
            }

            if ($debug && (($x + 1) % 500 === 0 || $x + 1 === $width)) {
                $percent = round((($x + 1) / $width) * 100, 2);
                echo "[TILES] Loaded " . ($x + 1)
                    . "/{$width} columns ({$percent}%)\n";
            }
        }

        // Final sentinel for the last column.
        $columnOffsets[$width] = $offset;

        if ($totalTiles !== $width * $height) {
            throw new RuntimeException(
                "Unexpected tile count: {$totalTiles}"
            );
        }

        if ($offset !== $sectionLength) {
            throw new RuntimeException(
                'Tile section boundary mismatch. '
                . "Expected {$sectionLength} bytes, read "
                . $offset
                . ' bytes.'
            );
        }
        $elapsed = (hrtime(true) - $startedAt) / 1_000_000_000;
        if ($debug) {
            echo "[SUCCESS] Tile section validated.\n";
            echo "[WORLD] Tile indexing completed in "
                . number_format($elapsed, 3) . " seconds.\n";
        }
        return new WorldTileStorage(
            $width,
            $height,
            $tileData,
            $columnOffsets,
            $header->tileFrameImportant,
            $totalRuns,
            $activeTiles,
            $wallTiles,
            $liquidTiles
        );
    }

    /**
     * Scan a tile run without constructing a WorldTile object.
     *
     * @return array{0:int, 1:bool, 2:bool, 3:bool}
     */
    private static function scanRun(
        WorldFileReader $reader,
        array $tileFrameImportant
    ): array {

        $header1 = $reader->readByte();

        $header2 = ($header1 & 0x01)
            ? $reader->readByte()
            : 0;

        $header3 = ($header2 & 0x01)
            ? $reader->readByte()
            : 0;

        if ($header3 & 0x01) {
            $reader->readByte();
        }

        $active = ($header1 & 0x02) !== 0;
        $hasWall = false;
        $hasLiquid = false;

        // Tile data.
        if ($active) {

            $tileType = ($header1 & 0x20)
                ? $reader->readUInt16()
                : $reader->readByte();

            if (!array_key_exists($tileType, $tileFrameImportant)) {
                throw new RuntimeException(
                    "Unknown tile frame entry: {$tileType}"
                );
            }

            // Skip frame coordinates.
            if ($tileFrameImportant[$tileType]) {
                $reader->readBytes(4);
            }

            // Skip tile paint.
            if ($header3 & 0x08) {
                $reader->readByte();
            }
        }

        // Wall data.
        $wallType = 0;

        if ($header1 & 0x04) {

            $wallType = $reader->readByte();

            if ($header3 & 0x10) {
                $reader->readByte();
            }
        }

        // Liquid data.
        if (($header1 & 0x18) !== 0) {
            $hasLiquid = $reader->readByte() > 0;
        }

        // Extended wall ID.
        if ($header3 & 0x40) {
            $wallType |= $reader->readByte() << 8;
        }

        $hasWall = $wallType !== 0;

        // Run-length encoding.
        $additionalTiles = match ($header1 >> 6) {
            0 => 0,
            1 => $reader->readByte(),
            2, 3 => $reader->readInt16(),
        };

        if ($additionalTiles < 0) {
            throw new RuntimeException(
                "Invalid tile RLE count: {$additionalTiles}"
            );
        }

        return [
            $additionalTiles + 1,
            $active,
            $hasWall,
            $hasLiquid
        ];
    }
    // ==============================
    // Individual Tile Run
    // ==============================

    /**
     * Decode one tile record and its vertical run.
     *
     * @return array{0: WorldTile, 1: int}
     */
    public static function readRun(
        WorldFileReader $reader,
        array $tileFrameImportant
    ): array {

        // Variable-length tile headers.
        $header1 = $reader->readByte();

        $header2 = ($header1 & 0x01) !== 0
            ? $reader->readByte()
            : 0;

        $header3 = ($header2 & 0x01) !== 0
            ? $reader->readByte()
            : 0;

        $header4 = ($header3 & 0x01) !== 0
            ? $reader->readByte()
            : 0;

        // Default tile properties.
        $tileType = null;
        $wallType = 0;

        $frameX = null;
        $frameY = null;

        $tileColor = 0;
        $wallColor = 0;

        $liquidType = WorldTile::LIQUID_NONE;
        $liquidAmount = 0;

        // ==============================
        // Tile Type
        // ==============================

        if (($header1 & 0x02) !== 0) {

            $tileType = ($header1 & 0x20) !== 0
                ? $reader->readUInt16()
                : $reader->readByte();

            if (!array_key_exists(
                $tileType,
                $tileFrameImportant
            )) {
                throw new RuntimeException(
                    "Unknown tile frame entry: {$tileType}"
                );
            }

            // Frame-important tiles contain frame X/Y.
            if ($tileFrameImportant[$tileType]) {
                $frameX = $reader->readInt16();
                $frameY = $reader->readInt16();
            }

            // Tile paint.
            if (($header3 & 0x08) !== 0) {
                $tileColor = $reader->readByte();
            }
        }

        // ==============================
        // Wall
        // ==============================

        if (($header1 & 0x04) !== 0) {

            $wallType = $reader->readByte();

            if (($header3 & 0x10) !== 0) {
                $wallColor = $reader->readByte();
            }
        }

        // ==============================
        // Liquids
        // ==============================

        $liquidType = ($header1 >> 3) & 0x03;

        if ($liquidType !== WorldTile::LIQUID_NONE) {

            $liquidAmount = $reader->readByte();

            if (($header3 & 0x80) !== 0) {
                $liquidType = WorldTile::LIQUID_SHIMMER;
            }
        }

        // ==============================
        // Extended Wall ID
        // ==============================

        if (($header3 & 0x40) !== 0) {

            $wallType |= $reader->readByte() << 8;
        }

        // ==============================
        // Wires
        // ==============================

        $wireMask = 0;

        if (($header2 & 0x02) !== 0) {
            $wireMask |= WorldTile::WIRE_RED;
        }

        if (($header2 & 0x04) !== 0) {
            $wireMask |= WorldTile::WIRE_BLUE;
        }

        if (($header2 & 0x08) !== 0) {
            $wireMask |= WorldTile::WIRE_GREEN;
        }

        if (($header3 & 0x20) !== 0) {
            $wireMask |= WorldTile::WIRE_YELLOW;
        }

        // ==============================
        // Tile Shape
        // ==============================

        $shape = ($header2 >> 4) & 0x07;

        // ==============================
        // Actuators
        // ==============================

        $actuator = ($header3 & 0x02) !== 0;
        $inactive = ($header3 & 0x04) !== 0;

        // ==============================
        // Coatings
        // ==============================

        $invisibleBlock = ($header4 & 0x02) !== 0;
        $invisibleWall = ($header4 & 0x04) !== 0;

        $fullBrightBlock = ($header4 & 0x08) !== 0;
        $fullBrightWall = ($header4 & 0x10) !== 0;

        // ==============================
        // Run-Length Encoding
        // ==============================

        $rleType = ($header1 >> 6) & 0x03;

        $additionalTiles = match ($rleType) {
            0 => 0,
            1 => $reader->readByte(),
            2, 3 => $reader->readInt16(),
        };

        if ($additionalTiles < 0) {
            throw new RuntimeException(
                "Invalid tile RLE count: {$additionalTiles}"
            );
        }

        $tile = new WorldTile(
            tileType: $tileType,
            wallType: $wallType,
            frameX: $frameX,
            frameY: $frameY,
            tileColor: $tileColor,
            wallColor: $wallColor,
            liquidType: $liquidType,
            liquidAmount: $liquidAmount,
            shape: $shape,
            wireMask: $wireMask,
            actuator: $actuator,
            inactive: $inactive,
            invisibleBlock: $invisibleBlock,
            invisibleWall: $invisibleWall,
            fullBrightBlock: $fullBrightBlock,
            fullBrightWall: $fullBrightWall
        );

        return [
            $tile,
            $additionalTiles + 1,
        ];
    }
}
