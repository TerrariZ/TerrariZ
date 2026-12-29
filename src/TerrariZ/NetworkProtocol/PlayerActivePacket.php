<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;

final class PlayerActivePacket
{
    public const PACKET_ID = 14;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(
        int $playerId,
        bool $active
    ): Packet {

        return new Packet(
            self::PACKET_ID,
            pack(
                'CC',
                $playerId,
                $active ? 1 : 0
            )
        );
    }
}