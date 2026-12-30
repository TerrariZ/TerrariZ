<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;

use TerrariZ\Server\Server;
use TerrariZ\World\WorldSectionPlanner;

final class RequestEssentialTilesPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 8;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {

        // Packet 8 contains exactly 9 payload bytes.
        if ($reader->remaining() !== 9) {
            throw new RuntimeException(
                'Invalid Request Essential Tiles packet size.'
            );
        }

        $spawnX = $reader->readInt32();
        $spawnY = $reader->readInt32();

        $teamBasedSpawn = $reader->readByte();

        // Validate connection state.
        if (
            $client->getState()
                !== ClientSession::STATE_AUTHENTICATED
            || $client->getPlayerSlot() === null
        ) {
            throw new RuntimeException(
                'Essential tiles requested before authentication.'
            );
        }

        // This request is only expected once
        // during the initial connection phase.
        if (
            $server->getEssentialTileRequest($client)
            !== null
        ) {
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Duplicate essential tile request "
                . "from client #{$client->getId()}."
                . PHP_EOL;
}
            return;
        }

        $world = $server->getWorld();
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Client #{$client->getId()} "
            . "requested essential tiles."
            . PHP_EOL;

        echo "[WORLD] Requested Spawn X: {$spawnX}\n";
        echo "[WORLD] Requested Spawn Y: {$spawnY}\n";

        echo "[WORLD] Team-Based Spawn: "
            . $teamBasedSpawn
            . PHP_EOL;

        echo "[WORLD] Default Spawn X: "
            . $world->getSpawnX()
            . PHP_EOL;

        echo "[WORLD] Default Spawn Y: "
            . $world->getSpawnY()
            . PHP_EOL;
}
        if (
            $spawnX !== -1
            && $spawnY !== -1
            && !$world->tiles->isInBounds($spawnX, $spawnY)
        ) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Requested spawn is outside world bounds.\n";
            }
        }

        // No live portal system exists yet.
        $portalPositions = [];

        $sections = WorldSectionPlanner::plan(
            $world,
            $spawnX,
            $spawnY,
            $portalPositions
        );

        $server->setEssentialTileRequest(
            $client,
            [
                'spawnX' => $spawnX,
                'spawnY' => $spawnY,
                'teamBasedSpawn' => $teamBasedSpawn,
                'sections' => $sections,
            ]
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Total Sections X: "
            . WorldSectionPlanner::getSectionCountX($world)
            . PHP_EOL;

        echo "[WORLD] Total Sections Y: "
            . WorldSectionPlanner::getSectionCountY($world)
            . PHP_EOL;

        echo "[WORLD] Essential Sections: "
            . count($sections)
            . PHP_EOL;
}
        $totalTiles = 0;

        foreach ($sections as $section) {

            $totalTiles +=
                $section['width'] * $section['height'];
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[SECTION] "
                . "X: {$section['sectionX']} "
                . "Y: {$section['sectionY']} "
                . "| Tile X: {$section['x']} "
                . "Tile Y: {$section['y']} "
                . "| Size: {$section['width']}"
                . "x{$section['height']}"
                . PHP_EOL;
}
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Essential Tiles: {$totalTiles}"
            . PHP_EOL;

        echo "[SUCCESS] Essential tile request prepared.\n";


echo "[WORLD] Beginning essential tile transmission.\n";
}

$server->sendEssentialTiles(
    $client,
    $sections
);
    }
}
