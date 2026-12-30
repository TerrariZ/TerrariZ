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

    public function stripGrass(int $x, int $y): bool
    {
        return $this->editRecord(
            $x, $y,
            fn (string $record): ?string =>
                WorldTileRecordEditor::stripGrass($record, $this->tileFrameImportant)
        );
    }

    public function knowsTileType(int $type): bool
    {
        return array_key_exists($type, $this->tileFrameImportant);
    }

    public function isFrameImportant(int $type): bool
    {
        return (bool) ($this->tileFrameImportant[$type] ?? false);
    }

    /**
     * Identify a supported framed pile's footprint by its frame coordinates.
     * Only clear cells with exactly matching type and frame offsets, so
     * unrelated adjacent rocks and plants remain intact.
     *
     * @return list<array{x:int,y:int}>
     */
    public function killDecoration(int $x, int $y): array
    {
        if (!$this->isInBounds($x, $y)) {
            return [];
        }
        $tile = $this->getTile($x, $y);
        $type = $tile->tileType;
        if (!WorldTileRecordEditor::isSurfaceDecoration($type)) {
            return [];
        }

        [$width, $height] = match ($type) {
            185 => [($tile->frameY ?? 0) === 0 ? 1 : 2, 1],
            186, 187, 233, 647, 651 => [3, 2],
            648, 652 => [2, 2],
            649 => [2, 1],
            default => [1, 1],
        };

        $fx = $tile->frameX ?? 0;
        $fy = $tile->frameY ?? 0;
        $localX = intdiv(max(0, $fx), 18) % $width;
        $localY = intdiv(max(0, $fy), 18) % $height;
        $left = $x - $localX;
        $top = $y - $localY;
        $frameLeft = $fx - $localX * 18;
        $frameTop = $fy - $localY * 18;
        $changed = [];

        for ($dx = 0; $dx < $width; $dx++) {
            for ($dy = 0; $dy < $height; $dy++) {
                $tx = $left + $dx;
                $ty = $top + $dy;
                if (!$this->isInBounds($tx, $ty)) {
                    continue;
                }
                $candidate = $this->getTile($tx, $ty);
                if ($candidate->tileType !== $type) {
                    continue;
                }
                if (($width > 1 || $height > 1)
                    && ($candidate->frameX !== $frameLeft + $dx * 18
                        || $candidate->frameY !== $frameTop + $dy * 18)) {
                    continue;
                }
                if ($this->killTile($tx, $ty)) {
                    $changed[] = ['x' => $tx, 'y' => $ty];
                }
            }
        }

        return $changed;
    }

    /**
     * Remove the connected tree above the struck row, including attached
     * branches/roots in that row. Preserve the lower trunk on a high cut.
     * A conservative bounded search prevents unrelated large edits.
     *
     * @return list<array{x:int,y:int}>
     */
    public function killTree(int $x, int $y): array
    {
        if (!$this->isInBounds($x, $y)) {
            return [];
        }
        $type = $this->getTile($x, $y)->tileType;
        if (!WorldTileRecordEditor::isTreeType($type)) {
            return [];
        }

        $queue = [[$x, $y]];
        $seen = [];
        $targets = [];

        for ($index = 0; $index < count($queue); $index++) {
            [$tx, $ty] = $queue[$index];
            $key = "{$tx}:{$ty}";
            if (isset($seen[$key]) || !$this->isInBounds($tx, $ty) || $ty > $y) {
                continue;
            }
            $seen[$key] = true;
            if ($this->getTile($tx, $ty)->tileType !== $type) {
                continue;
            }

            // Ordinary trees fit well within this rectangle. Do not
            // partially remove a connected formation outside the bounds.
            if (abs($tx - $x) > 3 || $y - $ty > 80 || count($targets) >= 256) {
                return [];
            }

            $base = $this->getOriginalTileRun($tx, $ty)['data'];
            $current = $this->modifiedTiles[$tx][$ty] ?? $base;
            $updated = WorldTileRecordEditor::editBlock(
                $current, $this->tileFrameImportant, null
            );
            if ($updated === null || $updated === $current) {
                return [];
            }
            $this->decodeSingleTile($updated);
            $targets[] = ['x' => $tx, 'y' => $ty];

            $queue[] = [$tx, $ty - 1];
            $queue[] = [$tx - 1, $ty];
            $queue[] = [$tx + 1, $ty];
            // Include branches reached from above without removing the
            // trunk below the struck row.
            $queue[] = [$tx, $ty + 1];
        }

        $changed = [];
        foreach ($targets as $target) {
            if ($this->killTile($target['x'], $target['y'])) {
                $changed[] = $target;
            }
        }
        return $changed;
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

    /**
     * Persist a verified single-cell frame from an inbound tile square.
     * Never replace an occupied tile of a different type via this path.
     */
    public function applyFramedCell(int $x, int $y, int $type, int $frameX, int $frameY): bool
    {
        return $this->editRecord(
            $x, $y,
            fn (string $record): ?string => WorldTileRecordEditor::editFramedCell(
                $record, $this->tileFrameImportant, $type, $frameX, $frameY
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
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Tile record validation failed: "
            
                . $exception->getMessage()
                . PHP_EOL;
            }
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
