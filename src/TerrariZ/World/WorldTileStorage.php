<?php

declare(strict_types=1);

namespace TerrariZ\World;

use Generator;
use OutOfBoundsException;
use RuntimeException;

final class WorldTileStorage
{
    /**
     * Only modified coordinates are stored here.
     * Coordinates are sorted by Y within each column.
     *
     * @var array<int, array<int, string>>
     */
    private array $modifiedTiles = [];

    private int $modifiedTileCount = 0;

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

    /*
    |--------------------------------------------------------------------------
    | World dimensions
    |--------------------------------------------------------------------------
    */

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
        // Size of the original immutable terrain data.
        return strlen($this->tileData);
    }

    public function getModifiedTileCount(): int
    {
        return $this->modifiedTileCount;
    }

    public function isInBounds(int $x, int $y): bool
    {
        return $x >= 0
            && $x < $this->width
            && $y >= 0
            && $y < $this->height;
    }

    /*
    |--------------------------------------------------------------------------
    | World mutations
    |--------------------------------------------------------------------------
    */

    public function killTile(int $x, int $y): bool
    {
        return $this->editRecord(
            $x,
            $y,
            fn (string $record): ?string =>
                WorldTileRecordEditor::editBlock(
                    $record,
                    $this->tileFrameImportant,
                    null
                )
        );
    }

    public function placeTile(
        int $x,
        int $y,
        int $type,
        int $style = 0,
        bool $replace = false
    ): bool {
        return $this->editRecord(
            $x,
            $y,
            fn (string $record): ?string =>
                WorldTileRecordEditor::editBlock(
                    $record,
                    $this->tileFrameImportant,
                    $type,
                    $style,
                    $replace
                )
        );
    }

    public function killWall(int $x, int $y): bool
    {
        return $this->editRecord(
            $x,
            $y,
            fn (string $record): ?string =>
                WorldTileRecordEditor::editWall(
                    $record,
                    $this->tileFrameImportant,
                    null
                )
        );
    }

    public function placeWall(
        int $x,
        int $y,
        int $type,
        bool $replace = false
    ): bool {
        return $this->editRecord(
            $x,
            $y,
            fn (string $record): ?string =>
                WorldTileRecordEditor::editWall(
                    $record,
                    $this->tileFrameImportant,
                    $type,
                    $replace
                )
        );
    }

    private function editRecord(
        int $x,
        int $y,
        callable $editor
    ): bool {
        if (!$this->isInBounds($x, $y)) {
            return false;
        }

        // Compare with the original record so reverting a tile
        // can remove its override and recover the memory.
        $base = $this->getOriginalTileRun($x, $y)['data'];
        $alreadyModified = isset($this->modifiedTiles[$x][$y]);

        $current = $this->modifiedTiles[$x][$y] ?? $base;
        $updated = $editor($current);

        if ($updated === null || $updated === $current) {
            return false;
        }

        // Validate the new record with the existing world decoder
        // before publishing it to any other client.
        try {
            $this->decodeSingleTile($updated);
        } catch (RuntimeException $exception) {
            echo "[WARNING] Tile record validation failed: "
                . $exception->getMessage()
                . PHP_EOL;
            return false;
        }

        if ($updated === $base) {
            if ($alreadyModified) {
                unset($this->modifiedTiles[$x][$y]);
                $this->modifiedTileCount--;

                if ($this->modifiedTiles[$x] === []) {
                    unset($this->modifiedTiles[$x]);
                }
            }

            return true;
        }

        $this->modifiedTiles[$x][$y] = $updated;

        if (!$alreadyModified) {
            $this->modifiedTileCount++;

            ksort($this->modifiedTiles[$x], SORT_NUMERIC);
        }

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Original compressed tile runs
    |--------------------------------------------------------------------------
    */

    /**
     * @return Generator<int, array{
     *     y: int,
     *     length: int,
     *     tile: WorldTile,
     *     data: string
     * }>
     */
    private function getOriginalColumnRuns(int $x): Generator
    {
        if ($x < 0 || $x >= $this->width) {
            throw new OutOfBoundsException(
                "Invalid tile column: {$x}"
            );
        }

        $reader = new WorldFileReader($this->tileData);

        $reader->seek($this->columnOffsets[$x]);

        $columnEnd = $this->columnOffsets[$x + 1]
            ?? strlen($this->tileData);

        $y = 0;

        while ($y < $this->height) {
            $start = $reader->getOffset();

            [$tile, $length] = WorldTileReader::readRun(
                $reader,
                $this->tileFrameImportant
            );

            $end = $reader->getOffset();

            if (
                $length <= 0
                || $length > $this->height - $y
                || $end > $columnEnd
            ) {
                throw new RuntimeException(
                    "Invalid tile run in column {$x}."
                );
            }

            $header = ord($this->tileData[$start]);

            $rleBytes = match (($header >> 6) & 3) {
                0 => 0,
                1 => 1,
                2, 3 => 2,
            };

            $recordLength = $end - $start - $rleBytes;

            if ($recordLength <= 0) {
                throw new RuntimeException(
                    'Invalid encoded tile record length.'
                );
            }

            $record = substr(
                $this->tileData,
                $start,
                $recordLength
            );

            // Strip the RLE bits: the record now describes one tile.
            $record[0] = chr($header & 0x3F);

            yield [
                'y' => $y,
                'length' => $length,
                'tile' => $tile,
                'data' => $record,
            ];

            $y += $length;
        }

        if ($reader->getOffset() !== $columnEnd) {
            throw new RuntimeException(
                "Column {$x} boundary mismatch."
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Effective terrain (base data plus modified tiles)
    |--------------------------------------------------------------------------
    */

    /**
     * Split an original run only where edited coordinates occur.
     *
     * @return Generator<int, array{
     *     y: int,
     *     length: int,
     *     tile: WorldTile,
     *     data: string
     * }>
     */
    private function getEffectiveColumnRuns(int $x): Generator
    {
        $edits = $this->modifiedTiles[$x] ?? [];

        if ($edits === []) {
            yield from $this->getOriginalColumnRuns($x);
            return;
        }

        $positions = array_keys($edits);
        $editIndex = 0;
        $editCount = count($positions);

        foreach ($this->getOriginalColumnRuns($x) as $run) {
            $cursor = $run['y'];
            $end = $cursor + $run['length'];

            while (
                $editIndex < $editCount
                && $positions[$editIndex] < $end
            ) {
                $editY = $positions[$editIndex];

                if ($editY > $cursor) {
                    yield [
                        'y' => $cursor,
                        'length' => $editY - $cursor,
                        'tile' => $run['tile'],
                        'data' => $run['data'],
                    ];
                }

                $record = $edits[$editY];

                yield [
                    'y' => $editY,
                    'length' => 1,
                    'tile' => $this->decodeSingleTile($record),
                    'data' => $record,
                ];

                $cursor = $editY + 1;
                $editIndex++;
            }

            if ($cursor < $end) {
                yield [
                    'y' => $cursor,
                    'length' => $end - $cursor,
                    'tile' => $run['tile'],
                    'data' => $run['data'],
                ];
            }
        }
    }

    private function decodeSingleTile(string $record): WorldTile
    {
        $reader = new WorldFileReader($record);

        [$tile, $length] = WorldTileReader::readRun(
            $reader,
            $this->tileFrameImportant
        );

        if ($length !== 1 || $reader->getOffset() !== strlen($record)) {
            throw new RuntimeException(
                'Modified tile record did not decode as exactly one tile.'
            );
        }

        return $tile;
    }

    private function getOriginalTileRun(int $x, int $y): array
    {
        if (!$this->isInBounds($x, $y)) {
            throw new OutOfBoundsException(
                "Invalid tile coordinates: {$x}, {$y}"
            );
        }

        foreach ($this->getOriginalColumnRuns($x) as $run) {
            if ($y >= $run['y'] && $y < $run['y'] + $run['length']) {
                return $run;
            }
        }

        throw new RuntimeException(
            "Unable to retrieve tile: {$x}, {$y}"
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Public column and individual tile access
    |--------------------------------------------------------------------------
    */

    /**
     * @return Generator<int, array{
     *     y: int,
     *     length: int,
     *     tile: WorldTile
     * }>
     */
    public function getColumnRuns(int $x): Generator
    {
        foreach ($this->getEffectiveColumnRuns($x) as $run) {
            yield [
                'y' => $run['y'],
                'length' => $run['length'],
                'tile' => $run['tile'],
            ];
        }
    }

    /**
     * Used by WorldSectionEncoder. Includes all current tile edits.
     *
     * @return Generator<int, array{
     *     y: int,
     *     length: int,
     *     data: string
     * }>
     */
    public function getEncodedColumnRuns(int $x): Generator
    {
        foreach ($this->getEffectiveColumnRuns($x) as $run) {
            yield [
                'y' => $run['y'],
                'length' => $run['length'],
                'data' => $run['data'],
            ];
        }
    }

    public function getTile(int $x, int $y): WorldTile
    {
        if (!$this->isInBounds($x, $y)) {
            throw new OutOfBoundsException(
                "Invalid tile coordinates: {$x}, {$y}"
            );
        }

        if (isset($this->modifiedTiles[$x][$y])) {
            return $this->decodeSingleTile(
                $this->modifiedTiles[$x][$y]
            );
        }

        return $this->getOriginalTileRun($x, $y)['tile'];
    }
}
