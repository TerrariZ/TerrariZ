<?php

declare(strict_types=1);

namespace TerrariZ\World;

use Generator;
use OutOfBoundsException;
use RuntimeException;

final class WorldTileStorage
{
    public function __construct(
        public readonly int $width,
        public readonly int $height,
        private readonly string $tileData,
        private readonly array $columnOffsets,
        private readonly array $tileFrameImportant,
        public readonly int $totalRuns,
        public readonly int $activeTiles,
        public readonly int $wallTiles,
        public readonly int $liquidTiles
    ) {}

    // ==============================
    // World Dimensions
    // ==============================

    public function getWidth(): int
    {
        return $this->width;
    }

    public function getHeight(): int
    {
        return $this->height;
    }

    public function getTileCount(): int
    {
        return $this->width * $this->height;
    }

    public function getEncodedSize(): int
    {
        return strlen($this->tileData);
    }

    public function isInBounds(int $x, int $y): bool
    {
        return $x >= 0
            && $x < $this->width
            && $y >= 0
            && $y < $this->height;
    }

    // ==============================
    // Column Reading
    // ==============================

    /**
     * @return Generator<int, array{
     *     y: int,
     *     length: int,
     *     tile: WorldTile
     * }>
     */
    public function getColumnRuns(int $x): Generator
    {
        if ($x < 0 || $x >= $this->width) {
            throw new OutOfBoundsException(
                "Invalid tile column: {$x}"
            );
        }

        $reader = new WorldFileReader($this->tileData);

        $reader->seek($this->columnOffsets[$x]);

        $y = 0;

        while ($y < $this->height) {

            [$tile, $length] = WorldTileReader::readRun(
                $reader,
                $this->tileFrameImportant
            );

            if ($length > $this->height - $y) {
                throw new RuntimeException(
                    "Invalid tile run in column {$x}."
                );
            }

            yield [
                'y' => $y,
                'length' => $length,
                'tile' => $tile,
            ];

            $y += $length;
        }

        if (
            $reader->getOffset()
            !== $this->columnOffsets[$x + 1]
        ) {
            throw new RuntimeException(
                "Column {$x} boundary mismatch."
            );
        }
    }

    // ==============================
    // Individual Tile Access
    // ==============================

    public function getTile(
        int $x,
        int $y
    ): WorldTile {

        if (!$this->isInBounds($x, $y)) {
            throw new OutOfBoundsException(
                "Invalid tile coordinates: {$x}, {$y}"
            );
        }

        foreach ($this->getColumnRuns($x) as $run) {

            $startY = $run['y'];
            $endY = $startY + $run['length'];

            if ($y >= $startY && $y < $endY) {
                return $run['tile'];
            }
        }

        throw new RuntimeException(
            "Unable to retrieve tile: {$x}, {$y}"
        );
    }
    /*
|--------------------------------------------------------------------------
| Encoded Tile Column Access
|--------------------------------------------------------------------------
*/

public function getEncodedColumnRuns(int $x): \Generator
{
    if ($x < 0 || $x >= $this->width) {
        throw new \OutOfBoundsException(
            "Invalid tile column: {$x}"
        );
    }

    $reader = new WorldFileReader(
        $this->tileData
    );

    $reader->seek(
        $this->columnOffsets[$x]
    );

    $columnEnd = $this->columnOffsets[$x + 1]
        ?? strlen($this->tileData);

    $y = 0;

    while ($y < $this->height) {

        $start = $reader->getOffset();

        [, $runLength] = WorldTileReader::readRun(
            $reader,
            $this->tileFrameImportant
        );

        $end = $reader->getOffset();

        if (
            $runLength <= 0
            || $y + $runLength > $this->height
            || $end > $columnEnd
        ) {
            throw new \RuntimeException(
                "Invalid tile run in column {$x}."
            );
        }

        // Read the original tile header.
        $header = ord($this->tileData[$start]);

        // Determine the size of the RLE suffix.
        $rleType = ($header >> 6) & 3;

        $rleBytes = match ($rleType) {
            0 => 0,
            1 => 1,
            2, 3 => 2,
        };

        $recordLength = $end - $start - $rleBytes;

        if ($recordLength <= 0) {
            throw new \RuntimeException(
                'Invalid encoded tile record length.'
            );
        }

        // Extract the original tile record.
        $record = substr(
            $this->tileData,
            $start,
            $recordLength
        );

        // Remove vertical run-length encoding flags.
        $record[0] = chr($header & 0x3F);

        yield [
            'y' => $y,
            'length' => $runLength,
            'data' => $record,
        ];

        $y += $runLength;
    }
}
}
