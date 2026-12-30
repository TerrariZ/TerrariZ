<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;

final class FinishedConnectingPacket
{
    public const PACKET_ID = 129;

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
}