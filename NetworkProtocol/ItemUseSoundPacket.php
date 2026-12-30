<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class ItemUseSoundPacket implements PacketInterface
{
    public const PACKET_ID = 152;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() !== 1) {
            throw new RuntimeException(
                'Invalid Item Use Sound payload.'
            );
        }

        $playerId = $reader->readByte();
        $player = $client->getPlayer();

        if (
            $playerId !== $client->getPlayerSlot()
            || $client->isClosing()
            || $player === null
            || !$player->hasSpawned()
        ) {
            return;
        }

        $server->synchronizeHeldItem($client);

        $server->broadcastToPlayers(
            self::create($playerId),
            $client
        );
    }

    public static function create(int $playerId): Packet
    {
        return new Packet(
            self::PACKET_ID,
            pack('C', $playerId)
        );
    }
}
