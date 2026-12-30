<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class PingPacket implements PacketInterface
{
    public const PACKET_ID = 154;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(): Packet
    {
        return new Packet(
            self::PACKET_ID,
            ''
        );
    }

   public function handle(
    PacketReader $reader,
    ClientSession $client,
    Server $server
): void {

    if ($reader->remaining() !== 0) {
        return;
    }

    $client->queuePacket(
        self::create()
    );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
    echo "[PING] Responded to client #"
        . $client->getId()
        . PHP_EOL;
}
}
}