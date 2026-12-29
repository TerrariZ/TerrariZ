<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

final class RequestWorldDataPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 6;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {

        if (
            $client->getState()
            !== ClientSession::STATE_AUTHENTICATED
            || $client->getPlayerSlot() === null
        ) {
            throw new RuntimeException(
                'World data requested before authentication.'
            );
        }

        if ($reader->remaining() !== 0) {
            throw new RuntimeException(
                'Request World Data packet contains unexpected data.'
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Client #{$client->getId()} "
            . "requested world data."
            . PHP_EOL;
}
        $world = $server->getWorld();

        $packet = WorldInfoPacket::create(
    $world,
    $server->getWorldClock()
);

        $client->queuePacket($packet);
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Queued World Info (#7) "
            . "for client #{$client->getId()}."
            . PHP_EOL;

        echo "[WORLD] Name: {$world->getName()}"
            . PHP_EOL;

        echo "[WORLD] Packet Size: {$packet->getLength()}"
            . PHP_EOL;
    }
    }
}
