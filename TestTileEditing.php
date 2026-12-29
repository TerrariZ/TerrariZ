<?php

declare(strict_types=1);

require_once __DIR__ . '/autoload.php';

use TerrariZ\World\WorldTileRecordEditor;
use TerrariZ\World\WorldTileStorage;

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException("[FAIL] {$message}");
    }

    echo "[PASS] {$message}" . PHP_EOL;
}

/**
 * Read the exact single-tile record that the section encoder will see.
 */
function recordAt(WorldTileStorage $storage, int $x, int $y): string
{
    foreach ($storage->getEncodedColumnRuns($x) as $run) {
        if ($y >= $run['y'] && $y < $run['y'] + $run['length']) {
            return $run['data'];
        }
    }

    throw new RuntimeException('Missing tile in test fixture.');
}

$frames = array_fill(0, 754, false);
$frames[21] = true;

// Two columns, four rows each:
// column 0: four empty tiles in one run
// column 1: four active dirt tiles with wall 1 and water amount 17
$data = hex2bin('40034e00011103');

$storage = new WorldTileStorage(
    2,
    4,
    $data,
    [0, 2, 7],
    $frames,
    2,
    4,
    4,
    4
);

check($storage->getTileCount() === 8, 'World dimensions unchanged.');
check(recordAt($storage, 0, 1) === hex2bin('00'), 'Original air record.');
check(recordAt($storage, 1, 1) === hex2bin('0e000111'), 'Original block, wall and water record.');

check($storage->placeTile(0, 1, 1), 'Place a block inside an air run.');

$runs = iterator_to_array($storage->getEncodedColumnRuns(0), false);

check(
    array_column($runs, 'y') === [0, 1, 2]
    && array_column($runs, 'length') === [1, 1, 2],
    'A modified coordinate splits exactly one base run.'
);

check(recordAt($storage, 0, 1) === hex2bin('0201'), 'Section encoder sees the placed block.');
check(recordAt($storage, 0, 0) === hex2bin('00'), 'Tile before edit remains unchanged.');
check(recordAt($storage, 0, 2) === hex2bin('00'), 'Tile after edit remains unchanged.');
check($storage->getModifiedTileCount() === 1, 'One sparse override.');

$storage->getTile(0, 1);
check(true, 'Edited record is available through getTile().');

check($storage->killTile(0, 1), 'Remove the placed block.');
check($storage->getModifiedTileCount() === 0, 'Reverting removes the override.');
check(
    count(iterator_to_array($storage->getEncodedColumnRuns(0), false)) === 1,
    'Original compressed run is restored.'
);

check($storage->killTile(1, 1), 'Remove block from a tile containing wall and liquid.');
check(recordAt($storage, 1, 1) === hex2bin('0c0111'), 'Wall and liquid survive block destruction.');

check($storage->placeTile(1, 1, 0), 'Restore original block.');
check($storage->getModifiedTileCount() === 0, 'Original block, wall and liquid restored.');

check($storage->killWall(1, 2), 'Remove wall behind a block.');
check(recordAt($storage, 1, 2) === hex2bin('0a0011'), 'Block and liquid survive wall removal.');

check($storage->placeWall(1, 2, 300), 'Place an extended wall ID.');
check(
    recordAt($storage, 1, 2) === hex2bin('0f0140002c1101'),
    '16-bit wall ID is encoded in the correct field order.'
);

check($storage->placeWall(1, 2, 1, true), 'Replace wall with original wall.');
check($storage->getModifiedTileCount() === 0, 'Wall edit reverts to original terrain.');

check(!$storage->placeTile(0, 1, 21), 'Framed tile placement is rejected.');
check(!$storage->placeTile(0, 1, 754), 'Unknown tile ID is rejected.');
check(!$storage->placeTile(-1, 0, 1), 'Out-of-world tile edit is rejected.');
check(!$storage->placeWall(0, 0, 65535), 'Unsupported wall ID is rejected.');

check($storage->placeTile(0, 3, 300), 'Place an extended unframed tile ID.');
check(recordAt($storage, 0, 3) === hex2bin('222c01'), '16-bit block ID is little-endian.');
check($storage->placeTile(0, 0, 1), 'Place a second edit before the first.');

$runs = iterator_to_array($storage->getEncodedColumnRuns(0), false);

check(
    array_column($runs, 'y') === [0, 1, 3]
    && array_column($runs, 'length') === [1, 2, 1],
    'Multiple overrides are streamed in coordinate order.'
);

check($storage->getModifiedTileCount() === 2, 'Two separate edited coordinates.');
check($storage->getEncodedSize() === strlen($data), 'Original compressed data remains intact.');

// Framed tile record with a wall. Wall edits may preserve existing frames.
$framed = hex2bin('06151200340001');
check(
    WorldTileRecordEditor::editBlock($framed, $frames, null) === null,
    'Framed block destruction is rejected.'
);
check(
    WorldTileRecordEditor::editWall($framed, $frames, null) === hex2bin('021512003400'),
    'Wall removal preserves an existing framed tile.'
);

// Wires, independent paint layers, liquid and coatings.
$painted = hex2bin('0f0f191e0007010911');
check(
    WorldTileRecordEditor::editBlock($painted, $frames, null)
        === hex2bin('0d0f1114010911'),
    'Block destruction preserves walls, wall paint, wires, liquid and wall coatings.'
);
check(
    WorldTileRecordEditor::editWall($painted, $frames, null)
        === hex2bin('0b0f090a000711'),
    'Wall destruction preserves block paint, wires, liquid and block coatings.'
);

echo "[SUCCESS] All mutable terrain tests completed." . PHP_EOL;
