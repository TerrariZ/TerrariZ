<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;
use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class PlayerZonePacket implements PacketInterface
{
    public static function getId(): int
    {
        return 36;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() !== 7) {
            throw new RuntimeException('Invalid player zone payload.');
        }

        $id = $reader->readByte();
        $zones = $reader->readBytes(6);
        $player = $client->getPlayer();

        if ($player === null || $id !== $client->getPlayerSlot()) {
            return;
        }

        $player->setZoneFlags($zones);

        if ($player->hasSpawned()) {
            $server->broadcastToPlayers(self::create($id, $zones), $client);
        }
    }

    public static function create(int $id, string $zones): Packet
    {
        if (strlen($zones) !== 6) {
            throw new RuntimeException('Invalid zone flags.');
        }

        return new Packet(self::getId(), pack('C', $id) . $zones);
    }
}
