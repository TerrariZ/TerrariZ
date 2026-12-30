<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;
use TerrariZ\World\WorldTileRecordEditor;
use TerrariZ\World\TerrainDropTable;

final class ModifyTilePacket implements PacketInterface
{
    public const PACKET_ID = 17;

    public const KILL_TILE = 0;
    public const PLACE_TILE = 1;
    public const KILL_WALL = 2;
    public const PLACE_WALL = 3;
    public const KILL_TILE_NO_ITEM = 4;
    public const KILL_TILE_ALTERNATE = 20;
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
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid tile coordinates.\n";
            }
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
            self::KILL_TILE, self::KILL_TILE_ALTERNATE => 'Kill Tile',
            self::PLACE_TILE => 'Place Tile',
            self::KILL_WALL => 'Kill Wall',
            self::PLACE_WALL => 'Place Wall',
            self::KILL_TILE_NO_ITEM => 'Kill Tile No Item',
            self::REPLACE_TILE => 'Replace Tile',
            self::REPLACE_WALL => 'Replace Wall',
            default => null,
        };

        if ($actionName === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[TILE] Unsupported action: {$action}\n";
            }
            return;
        }

        $framedPlacement = in_array($action, [self::PLACE_TILE, self::REPLACE_TILE], true)
            && WorldTileRecordEditor::isSupportedFramedCell($flags)
            && $tiles->isFrameImportant($flags);

        if ($framedPlacement && hypot(
            $player->getPositionX() - $x * 16.0,
            $player->getPositionY() - $y * 16.0
        ) > 512.0) {
            return;
        }

        $killBlock = in_array($action, [
            self::KILL_TILE, self::KILL_TILE_NO_ITEM, self::KILL_TILE_ALTERNATE,
        ], true);
        $oldType = $tiles->getTile($x, $y)->tileType;
        $substrate = WorldTileRecordEditor::grassSubstrate($oldType);

        // A failed pickaxe hit can strip the grass without destroying
        // the solid substrate. All other failed kills remain no-ops.
        if ($killBlock && $flags !== 0) {
            if ($flags === 1 && $substrate !== null
                && $tiles->stripGrass($x, $y)) {
                TileSquarePacket::broadcastTile($server, $x, $y);
                echo "[TILE] Grass stripped at {$x}, {$y}." . PHP_EOL;
            }
            return;
        }

        if ($action === self::KILL_WALL && $flags !== 0) {
            return;
        }

        $mining = $server->getItemManager()->getMiningDrops();
        $noItem = $action === self::KILL_TILE_NO_ITEM;

        if ($killBlock && WorldTileRecordEditor::isTreeType($oldType)) {
            $dropType = TerrainDropTable::tree($tiles, $x, $y, $oldType);
            $changed = $tiles->killTree($x, $y);
            foreach ($changed as $tile) {
                TileSquarePacket::broadcastTile($server, $tile['x'], $tile['y']);
            }

            // A basic material yield from the actual removed cells;
            // never generate drops for a duplicate or rejected chop.
            if ($dropType !== null && $changed !== []) {
                $mining->confirmed(
                    $client, $dropType, count($changed),
                    $x * 16.0, $y * 16.0, $noItem, 1400.0
                );
            }
            echo "[TREE] {$player->getName()} | Removed " . count($changed)
                . " tree tiles at {$x}, {$y}." . PHP_EOL;
            return;
        }

        if ($killBlock && WorldTileRecordEditor::isSurfaceDecoration($oldType)) {
            $changed = $tiles->killDecoration($x, $y);
            foreach ($changed as $tile) {
                TileSquarePacket::broadcastTile($server, $tile['x'], $tile['y']);
            }
            echo "[TILE] Removed " . count($changed) . " decoration tiles at {$x}, {$y}." . PHP_EOL;
            return;
        }

        $dropType = $killBlock ? TerrainDropTable::block($oldType) : null;

        // First mutate server-side terrain, then notify other clients.
        $changed = match ($action) {
            self::KILL_TILE,
            self::KILL_TILE_ALTERNATE,
            self::KILL_TILE_NO_ITEM => $tiles->killTile($x, $y),
            self::PLACE_TILE => $tiles->placeTile($x, $y, $flags, $style),
            self::REPLACE_TILE => $tiles->placeTile($x, $y, $flags, $style, true),
            self::KILL_WALL => $tiles->killWall($x, $y),
            self::PLACE_WALL => $tiles->placeWall($x, $y, $flags),
            self::REPLACE_WALL => $tiles->placeWall($x, $y, $flags, true),
            default => false,
        };

        if (!$changed) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[TILE] Edit not applied at {$x}, {$y} "
                . "(action {$action}, type/flags {$flags}, style {$style}; unchanged or unsupported).\n";
            }
            return;
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[TILE] {$player->getName()} | {$actionName}\n";
        echo "[TILE] Position: {$x}, {$y}\n";
        echo "[TILE] Flags: {$flags}\n";
        echo "[TILE] Style: {$style}\n";
        echo "[WORLD] Modified tiles: "
            . $tiles->getModifiedTileCount()
            . PHP_EOL;
}
        if ($framedPlacement) {
            // Other vanilla clients run their own placement/framing logic.
            // Do not overwrite the placer with our provisional base frame.
            // Exact packet-20 frames, if received later, update the record.
            $server->broadcastTileChange(
                self::create($action, $x, $y, $flags, $style),
                $x, $y, $client
            );
        } else {
            // Ordinary terrain uses authoritative exact square updates.
            TileSquarePacket::broadcastTile($server, $x, $y);
        }

        if ($dropType !== null) {
            $mining->confirmed(
                $client, $dropType, 1, $x * 16.0, $y * 16.0, $noItem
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
