<?php

declare(strict_types=1);

require_once __DIR__ . '/autoload.php';

use TerrariZ\World\WorldFileReader;
use TerrariZ\World\WorldFileHeader;
use TerrariZ\World\WorldMetadataReader;
use TerrariZ\World\WorldTileReader;
use TerrariZ\World\WorldSectionReader;

$path = __DIR__ . '/test.wld';

try {
    $reader = WorldFileReader::fromFile($path);

    $header = WorldFileHeader::read($reader);

    echo "[WORLD] Version: {$header->version}\n";
    echo "[WORLD] File Type: {$header->fileType}\n";
    echo "[WORLD] Revision: {$header->revision}\n";

    echo "[WORLD] Sections: "
        . count($header->sectionPointers) . "\n";

    echo "[WORLD] Tile Frame Entries: "
        . count($header->tileFrameImportant) . "\n";

    echo "[WORLD] Header End: "
        . $reader->getOffset() . "\n";

    foreach ($header->sectionPointers as $i => $pointer) {
        echo "[WORLD] Section {$i}: {$pointer}\n";
    }

    echo "[SUCCESS] World header loaded.\n";

    $metadata = WorldMetadataReader::read(
    $reader,
    $header
);

echo "[WORLD] Name: {$metadata->name}\n";
echo "[WORLD] Seed: {$metadata->seed}\n";
echo "[WORLD] World ID: {$metadata->worldId}\n";
echo "[WORLD] Width: {$metadata->width}\n";
echo "[WORLD] Height: {$metadata->height}\n";
echo "[WORLD] Game Mode: {$metadata->getGameModeName()}\n";
foreach ($metadata->specialWorldFlags as $flag => $enabled) {
    echo "[WORLD] {$flag}: "
        . ($enabled ? 'Yes' : 'No')
        . "\n";
}
echo "[WORLD] Generator Version: {$metadata->generatorVersion}\n";
echo "[WORLD] GUID: {$metadata->guid}\n";
echo "[WORLD] Left Bound: {$metadata->worldBounds['left']}\n";
echo "[WORLD] Right Bound: {$metadata->worldBounds['right']}\n";
echo "[WORLD] Top Bound: {$metadata->worldBounds['top']}\n";
echo "[WORLD] Bottom Bound: {$metadata->worldBounds['bottom']}\n";

echo "[WORLD] Metadata Read Offset: {$reader->getOffset()}\n";
echo "[WORLD] Metadata Section End: {$header->sectionPointers[1]}\n";

echo "[WORLD] Creation Time: {$metadata->creationTime}\n";
echo "[WORLD] Last Played: {$metadata->lastPlayed}\n";
echo "[WORLD] Moon Type: {$metadata->moonType}\n";

foreach ($metadata->treeX as $index => $position) {
    echo "[WORLD] Tree Position {$index}: {$position}\n";
}

foreach ($metadata->treeStyles as $index => $style) {
    echo "[WORLD] Tree Style {$index}: {$style}\n";
}

foreach ($metadata->caveBackX as $index => $position) {
    echo "[WORLD] Cave Background Position {$index}: {$position}\n";
}

foreach ($metadata->caveBackStyles as $index => $style) {
    echo "[WORLD] Cave Background Style {$index}: {$style}\n";
}

echo "[WORLD] Ice Background: {$metadata->iceBackStyle}\n";
echo "[WORLD] Jungle Background: {$metadata->jungleBackStyle}\n";
echo "[WORLD] Hell Background: {$metadata->hellBackStyle}\n";

echo "[WORLD] Spawn X: {$metadata->spawnX}\n";
echo "[WORLD] Spawn Y: {$metadata->spawnY}\n";

echo "[WORLD] Ground Level: {$metadata->groundLevel}\n";
echo "[WORLD] Rock Level: {$metadata->rockLevel}\n";

$state = $metadata->worldState;

echo "\n========== WORLD STATE ==========\n";

echo "[WORLD] Time: {$state['time']}\n";
echo "[WORLD] Day Time: " . ($state['dayTime'] ? 'Yes' : 'No') . "\n";
echo "[WORLD] Moon Phase: {$state['moonPhase']}\n";
echo "[WORLD] Blood Moon: " . ($state['bloodMoon'] ? 'Yes' : 'No') . "\n";
echo "[WORLD] Eclipse: " . ($state['eclipse'] ? 'Yes' : 'No') . "\n";

echo "[WORLD] Dungeon X: {$state['dungeonX']}\n";
echo "[WORLD] Dungeon Y: {$state['dungeonY']}\n";
echo "[WORLD] Crimson: " . ($state['isCrimson'] ? 'Yes' : 'No') . "\n";

echo "\n========== BOSS PROGRESSION ==========\n";

foreach ($state['progression'] as $boss => $defeated) {
    echo "[BOSS] {$boss}: " . ($defeated ? 'Defeated' : 'Not defeated') . "\n";
}

echo "\n========== WEATHER ==========\n";

echo "[WEATHER] Raining: " . ($state['isRaining'] ? 'Yes' : 'No') . "\n";
echo "[WEATHER] Rain Time: {$state['tempRainTime']}\n";
echo "[WEATHER] Maximum Rain: {$state['tempMaxRain']}\n";
echo "[WEATHER] Wind Speed: {$state['windSpeed']}\n";

echo "\n========== ANGLER ==========\n";

echo "[ANGLER] Saved: " . ($state['savedAngler'] ? 'Yes' : 'No') . "\n";
echo "[ANGLER] Current Quest: {$state['anglerQuest']}\n";
echo "[ANGLER] Stored Entries: " . count($state['anglers']) . "\n";

echo "\n========== WORLD DATA ==========\n";

echo "[WORLD] Killed Mob Entries: " . count($state['killedMobs']) . "\n";
echo "[WORLD] Claimable Banners: " . count($state['claimableBanners']) . "\n";
echo "[WORLD] Team Spawns: " . count($state['teamSpawns'] ?? []) . "\n";
echo "[WORLD] Manifest Length: " . strlen($state['worldManifestData'] ?? '') . "\n";
echo "[WORLD] Unknown Data Bytes: " . strlen($state['unknownData']) . "\n";

echo "\n[WORLD] Metadata Read Offset: {$reader->getOffset()}\n";
echo "[WORLD] Metadata Section End: {$header->sectionPointers[1]}\n";



echo "\n========== WORLD TILES ==========\n";

$startTime = microtime(true);

$tiles = WorldTileReader::read(
    $reader,
    $header,
    $metadata
);

$elapsed = round(
    microtime(true) - $startTime,
    2
);

echo "[WORLD] Total Tiles: "
    . $tiles->getTileCount() . "\n";

echo "[WORLD] Active Tiles: {$tiles->activeTiles}\n";
echo "[WORLD] Tiles With Walls: {$tiles->wallTiles}\n";
echo "[WORLD] Tiles With Liquids: {$tiles->liquidTiles}\n";
echo "[WORLD] Encoded Tile Runs: {$tiles->totalRuns}\n";

echo "[WORLD] Encoded Size: "
    . $tiles->getEncodedSize() . " bytes\n";

echo "[WORLD] Processing Time: {$elapsed} seconds\n";

echo "[WORLD] PHP Memory Usage: "
    . round(memory_get_usage(true) / 1048576, 2)
    . " MB\n";

echo "[WORLD] Peak Memory Usage: "
    . round(memory_get_peak_usage(true) / 1048576, 2)
    . " MB\n";

echo "[WORLD] Tile Read Offset: {$reader->getOffset()}\n";
echo "[WORLD] Tile Section End: {$header->sectionPointers[2]}\n";

// Test tile retrieval at the world spawn.

echo "\n========== SPAWN TILE ==========\n";

$tile = $tiles->getTile(
    $metadata->spawnX,
    $metadata->spawnY
);

echo "[TILE] X: {$metadata->spawnX}\n";
echo "[TILE] Y: {$metadata->spawnY}\n";

echo "[TILE] Active: "
    . ($tile->isActive() ? 'Yes' : 'No')
    . "\n";

echo "[TILE] Type: "
    . ($tile->tileType ?? 'Empty')
    . "\n";

echo "[TILE] Wall: {$tile->wallType}\n";
echo "[TILE] Liquid: {$tile->getLiquidName()}\n";
echo "[TILE] Liquid Amount: {$tile->liquidAmount}\n";

echo "[SUCCESS] World terrain test completed.\n";

echo "\n========== REMAINING WORLD SECTIONS ==========\n";

$sections = WorldSectionReader::read(
    $reader,
    $header,
    $metadata
);

echo "\n========== WORLD CONTENTS ==========\n";

echo "[WORLD] Chests: "
    . count($sections->chests) . "\n";

echo "[WORLD] Signs: "
    . count($sections->signs) . "\n";

echo "[WORLD] Town NPCs: "
    . count($sections->npcs) . "\n";

echo "[WORLD] Mobs: "
    . count($sections->mobs) . "\n";

echo "[WORLD] Tile Entities: "
    . count($sections->tileEntities) . "\n";

echo "[WORLD] Pressure Plates: "
    . count($sections->pressurePlates) . "\n";

echo "[WORLD] Housing Entries: "
    . count($sections->npcHousing) . "\n";

echo "\n========== NPC INFORMATION ==========\n";

foreach ($sections->npcs as $npc) {

    echo "[NPC] Name: {$npc['displayName']}\n";
    echo "[NPC] NetID: {$npc['netId']}\n";

    echo "[NPC] Position: "
        . "{$npc['positionX']}, "
        . "{$npc['positionY']}\n";

    echo "[NPC] Homeless: "
        . ($npc['homeless'] ? 'Yes' : 'No')
        . "\n";
}

echo "\n========== CREATIVE POWERS ==========\n";

foreach ($sections->creativePowers as $power) {

    $value = $power['value'];

    if (is_bool($value)) {
        $value = $value ? 'Yes' : 'No';
    }

    echo "[CREATIVE] {$power['name']}: {$value}\n";
}

echo "\n========== FINAL VALIDATION ==========\n";

echo "[WORLD] Footer Valid: "
    . ($sections->footer['valid'] ? 'Yes' : 'No')
    . "\n";

echo "[WORLD] Final Read Offset: "
    . $reader->getOffset() . "\n";

echo "[WORLD] File Length: "
    . $reader->getLength() . "\n";

echo "[WORLD] Peak Memory Usage: "
    . round(memory_get_peak_usage(true) / 1048576, 2)
    . " MB\n";

echo "[SUCCESS] Entire world file loaded.\n";

} catch (Throwable $exception) {
    echo "[ERROR] {$exception->getMessage()}\n";
}