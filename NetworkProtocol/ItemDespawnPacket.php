<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;
use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

final class ItemDespawnPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 151;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() !== 2) {
            throw new RuntimeException('Invalid item despawn payload.');
        }

        $server->getItemManager()->requestPickup(
            $client,
            $reader->readInt16()
        );
    }
}
