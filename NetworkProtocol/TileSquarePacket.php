<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\PacketWriter;
use TerrariZ\Server\Server;
use TerrariZ\World\WorldTile;
use TerrariZ\World\WorldTileRecordEditor;
use TerrariZ\World\WorldTileStorage;

/**
 * Send Tile Square [20], protocol 329.
 * Outbound squares contain server-owned terrain, not raw client payloads.
 */
final class TileSquarePacket implements PacketInterface
{
    public const PACKET_ID = 20;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(int $x, int $y, WorldTile $tile): Packet
    {
        $writer = new PacketWriter();
        $writer->writeInt16($x)->writeInt16($y)
            ->writeByte(1)->writeByte(1)->writeByte(0);

        $flags1 = ($tile->isActive() ? 1 : 0)
            | ($tile->hasWall() ? 4 : 0)
            | ($tile->hasLiquid() ? 8 : 0)
            | ($tile->hasWire(WorldTile::WIRE_RED) ? 16 : 0)
            | ($tile->isHalfBlock() ? 32 : 0)
            | ($tile->actuator ? 64 : 0)
            | ($tile->inactive ? 128 : 0);

        $flags2 = ($tile->hasWire(WorldTile::WIRE_BLUE) ? 1 : 0)
            | ($tile->hasWire(WorldTile::WIRE_GREEN) ? 2 : 0)
            | ($tile->tileColor !== 0 ? 4 : 0)
            | ($tile->wallColor !== 0 ? 8 : 0)
            | ($tile->isSloped() ? (($tile->shape - 1) << 4) : 0)
            | ($tile->hasWire(WorldTile::WIRE_YELLOW) ? 128 : 0);

        $flags3 = ($tile->fullBrightBlock ? 1 : 0)
            | ($tile->fullBrightWall ? 2 : 0)
            | ($tile->invisibleBlock ? 4 : 0)
            | ($tile->invisibleWall ? 8 : 0);

        $writer->writeByte($flags1)->writeByte($flags2)->writeByte($flags3);
        if ($tile->tileColor !== 0) {
            $writer->writeByte($tile->tileColor);
        }
        if ($tile->wallColor !== 0) {
            $writer->writeByte($tile->wallColor);
        }
        if ($tile->isActive()) {
            $writer->writeUInt16($tile->tileType);
            if ($tile->frameX !== null && $tile->frameY !== null) {
                $writer->writeInt16($tile->frameX)->writeInt16($tile->frameY);
            }
        }
        if ($tile->hasWall()) {
            $writer->writeUInt16($tile->wallType);
        }
        if ($tile->hasLiquid()) {
            $writer->writeByte($tile->liquidAmount)
                ->writeByte(max(0, $tile->liquidType - 1));
        }

        return $writer->toPacket(self::PACKET_ID);
    }

    public static function broadcastTile(
        Server $server,
        int $x,
        int $y,
        ?ClientSession $source = null
    ): void {
        $server->broadcastTileChange(
            self::create($x, $y, $server->getWorld()->getTile($x, $y)),
            $x, $y, $source
        );
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() < 7) {
            throw new RuntimeException('Invalid tile square header.');
        }

        $x = $reader->readInt16();
        $y = $reader->readInt16();
        $width = $reader->readByte();
        $height = $reader->readByte();
        $changeType = $reader->readByte();
        $tiles = $server->getWorld()->tiles;

        // Only small normal tile updates from a spawned player. Consume
        // unsupported payloads rather than relaying arbitrary tile states.
        if ($client->isClosing() || !$client->getPlayer()?->hasSpawned()
            || $width < 1 || $height < 1 || $width > 32 || $height > 32
            || $changeType !== 0
            || !$tiles->isInBounds($x, $y)
            || !$tiles->isInBounds($x + $width - 1, $y + $height - 1)) {
            $reader->readBytes($reader->remaining());
            return;
        }

        // Parse the entire square first, then apply only supported,
        // bounded terrain transitions and single-cell framed updates.
        $updates = [];
        try {
            for ($dx = 0; $dx < $width; $dx++) {
                for ($dy = 0; $dy < $height; $dy++) {
                    $updates[] = [
                        'x' => $x + $dx,
                        'y' => $y + $dy,
                        'state' => self::readTileState($reader, $tiles),
                    ];
                }
            }
            if ($reader->remaining() !== 0) {
                throw new RuntimeException('Unexpected tile square data.');
            }
        } catch (RuntimeException $e) {
            // Leave the authoritative terrain untouched for an unknown
            // or unsupported layout.
            $reader->readBytes($reader->remaining());
            echo "[TILE] Ignored tile square: " . $e->getMessage() . PHP_EOL;
            return;
        }

        $player = $client->getPlayer();
        // At most one new single-cell placement per incoming square.
        // Existing neighboring platforms may still receive frame changes.
        $newFramedPlacement = false;

        foreach ($updates as $update) {
            $tx = $update['x'];
            $ty = $update['y'];
            if (!$server->hasQueuedSection($client, intdiv($tx, 200), intdiv($ty, 150))
                || hypot($player->getPositionX() - $tx * 16.0,
                    $player->getPositionY() - $ty * 16.0) > 512.0) {
                continue;
            }

            $old = $tiles->getTile($tx, $ty)->tileType;
            $state = $update['state'];
            $type = $state['type'];
            $substrate = WorldTileRecordEditor::grassSubstrate($old);

            if (WorldTileRecordEditor::isSupportedFramedCell($type)
                && $state['frameX'] !== null && $state['frameY'] !== null
                && ($old === $type || ($old === null && !$newFramedPlacement))) {
                if ($tiles->applyFramedCell(
                    $tx, $ty, $type, $state['frameX'], $state['frameY']
                )) {
                    if ($old === null) {
                        $newFramedPlacement = true;
                    }
                    self::broadcastTile($server, $tx, $ty, $client);
                    if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
                        echo "[TILE] Framed cell {$type} at {$tx}, {$ty} | Frame "
                            . $state['frameX'] . ', ' . $state['frameY'] . PHP_EOL;
                    }
                }
            } elseif ($substrate !== null && $type === $substrate) {
                if ($tiles->stripGrass($tx, $ty)) {
                    self::broadcastTile($server, $tx, $ty);
                }
            } elseif ($type === null && WorldTileRecordEditor::isSurfaceDecoration($old)) {
                foreach ($tiles->killDecoration($tx, $ty) as $changed) {
                    self::broadcastTile($server, $changed['x'], $changed['y']);
                }
            }
        }
    }

    /** @return array{type:?int, frameX:?int, frameY:?int} */
    private static function readTileState(PacketReader $reader, WorldTileStorage $tiles): array
    {
        $flags1 = $reader->readByte();
        $flags2 = $reader->readByte();
        $flags3 = $reader->readByte();
        if (($flags1 & 2) !== 0 || ($flags3 & 0xF0) !== 0) {
            throw new RuntimeException('Unknown tile flags.');
        }

        if (($flags2 & 4) !== 0) {
            $reader->readByte();
        }
        if (($flags2 & 8) !== 0) {
            $reader->readByte();
        }

        $type = null;
        $frameX = null;
        $frameY = null;
        if (($flags1 & 1) !== 0) {
            $type = $reader->readUInt16();
            if (!$tiles->knowsTileType($type)) {
                throw new RuntimeException('Unknown tile type.');
            }
            if ($tiles->isFrameImportant($type)) {
                $frameX = $reader->readInt16();
                $frameY = $reader->readInt16();
            }
        }
        if (($flags1 & 4) !== 0) {
            $reader->readUInt16();
        }
        if (($flags1 & 8) !== 0) {
            $reader->readByte();
            $reader->readByte();
        }

        return ['type' => $type, 'frameX' => $frameX, 'frameY' => $frameY];
    }
}
