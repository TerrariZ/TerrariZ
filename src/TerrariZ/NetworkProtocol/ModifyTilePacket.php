<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class ModifyTilePacket implements PacketInterface
{
    public const PACKET_ID = 17;

    public const KILL_TILE = 0;
    public const PLACE_TILE = 1;
    public const KILL_WALL = 2;
    public const PLACE_WALL = 3;
    public const KILL_TILE_NO_ITEM = 4;
    public const REPLACE_TILE = 21;
    public const REPLACE_WALL = 22;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() !== 8) {
            throw new RuntimeException(
                'Invalid Modify Tile payload.'
            );
        }

        $action = $reader->readByte();
        $x = $reader->readInt16();
        $y = $reader->readInt16();
        $flags = $reader->readInt16();
        $style = $reader->readByte();

        $player = $client->getPlayer();

        if (
            $client->getPlayerSlot() === null
            || $client->isClosing()
            || $player === null
            || !$player->hasSpawned()
        ) {
            return;
        }

        $world = $server->getWorld();
        $tiles = $world->tiles;

        if (!$tiles->isInBounds($x, $y)) {
            echo "[WARNING] Invalid tile coordinates.\n";
            return;
        }

        if (!$server->hasQueuedSection(
            $client,
            intdiv($x, 200),
            intdiv($y, 150)
        )) {
            return;
        }

        $actionName = match ($action) {
            self::KILL_TILE => 'Kill Tile',
            self::PLACE_TILE => 'Place Tile',
            self::KILL_WALL => 'Kill Wall',
            self::PLACE_WALL => 'Place Wall',
            self::KILL_TILE_NO_ITEM => 'Kill Tile No Item',
            self::REPLACE_TILE => 'Replace Tile',
            self::REPLACE_WALL => 'Replace Wall',
            default => null,
        };

        if ($actionName === null) {
            echo "[TILE] Unsupported action: {$action}\n";
            return;
        }

        if (
            in_array($action, [
                self::KILL_TILE,
                self::KILL_TILE_NO_ITEM,
                self::KILL_WALL,
            ], true)
            && $flags !== 0
        ) {
            return;
        }

        // Capture the original block before mutating it for basic mining drops.
        $dropType = null;
        if ($action === self::KILL_TILE) {
            $dropType = match ($tiles->getTile($x, $y)->tileType) {
                0 => 2, // dirt
                1 => 3, // stone
                default => null,
            };
        }

        // First mutate server-side terrain, then notify other clients.
        $changed = match ($action) {
            self::KILL_TILE,
            self::KILL_TILE_NO_ITEM => $tiles->killTile($x, $y),
            self::PLACE_TILE => $tiles->placeTile($x, $y, $flags, $style),
            self::REPLACE_TILE => $tiles->placeTile($x, $y, $flags, $style, true),
            self::KILL_WALL => $tiles->killWall($x, $y),
            self::PLACE_WALL => $tiles->placeWall($x, $y, $flags),
            self::REPLACE_WALL => $tiles->placeWall($x, $y, $flags, true),
            default => false,
        };

        if (!$changed) {
            echo "[TILE] Edit not applied at {$x}, {$y} "
                . "(unchanged or unsupported).\n";
            return;
        }

        echo "[TILE] {$player->getName()} | {$actionName}\n";
        echo "[TILE] Position: {$x}, {$y}\n";
        echo "[TILE] Flags: {$flags}\n";
        echo "[TILE] Style: {$style}\n";
        echo "[WORLD] Modified tiles: "
            . $tiles->getModifiedTileCount()
            . PHP_EOL;

        $server->broadcastTileChange(
            self::create($action, $x, $y, $flags, $style),
            $x,
            $y,
            $client
        );

        if ($dropType !== null) {
            $server->getItemManager()->spawn(
                $dropType, 1, $x * 16.0, $y * 16.0
            );
        }
    }

    public static function create(
        int $action,
        int $x,
        int $y,
        int $flags,
        int $style
    ): Packet {
        return new Packet(
            self::PACKET_ID,
            pack('CvvvC', $action, $x, $y, $flags, $style)
        );
    }
}
