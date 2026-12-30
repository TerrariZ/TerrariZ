<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

final class RequestSectionPacket implements PacketInterface
{
    public const PACKET_ID = 159;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() !== 4) {
            throw new RuntimeException(
                'Invalid Request Section payload length.'
            );
        }

        $sectionX = $reader->readInt16() & 0xffff;
        $sectionY = $reader->readInt16() & 0xffff;

        $server->sendWorldSection(
            $client,
            $sectionX,
            $sectionY
        );
    }
}
