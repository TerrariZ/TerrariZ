<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;
use TerrariZ\Item\ItemEntity;
use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class ItemDropPacket implements PacketInterface
{
    public const PACKET_ID = 21;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() < 24) {
            throw new RuntimeException('Invalid item sync payload.');
        }

        $id = $reader->readInt16();
        $x = $reader->readFloat();
        $y = $reader->readFloat();
        $vx = $reader->readFloat();
        $vy = $reader->readFloat();
        $stack = $reader->readInt16();
        $prefix = $reader->readByte();
        $flags = $reader->readByte();
        $netId = $reader->readInt16();

        if (($flags & 4) !== 0) {
            $reader->readBool();
            $reader->readFloat();
        }
        if (($flags & 8) !== 0) {
            $reader->readByte();
        }

        if ($reader->remaining() !== 0) {
            throw new RuntimeException('Unexpected item sync data.');
        }

        if (!$client->getPlayer()?->hasSpawned() || $client->isClosing()) {
            return;
        }

        if (!is_finite($x) || !is_finite($y)
            || !is_finite($vx) || !is_finite($vy)) {
            return;
        }

        // A zero item type is the client's removal/pickup notification.
        if ($id >= 0 && $id < 400) {
            if ($netId === 0 || $stack === 0) {
                $server->getItemManager()->requestPickup($client, $id);
            } else {
                $server->getItemManager()->updateReservedItem(
                    $client, $id, $netId, $stack, $prefix, $x, $y
                );
            }
        }

        // Mining notifications may arrive before or after ModifyTile.
        // Sentinel 400 is only a hint, never a free item-spawn request.
        if ($id === 400 && $stack > 0 && $netId > 0) {
            $server->getItemManager()->getMiningDrops()->notify(
                $client, $netId, $stack, $prefix, $x, $y
            );
        }
    }

    public static function create(ItemEntity $item): Packet
    {
        return self::encode($item, $item->stack, $item->netId);
    }

    public static function createRemoval(ItemEntity $item): Packet
    {
        return self::encode($item, 0, 0);
    }

    private static function encode(ItemEntity $item, int $stack, int $netId): Packet
    {
        return new Packet(
            self::PACKET_ID,
            pack(
                'vggggvCCv',
                $item->id,
                $item->x,
                $item->y,
                0.0,
                0.0,
                $stack,
                $netId === 0 ? 0 : $item->prefix,
                0,
                $netId
            )
        );
    }
}
