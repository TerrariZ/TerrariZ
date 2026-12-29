<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;

final class WorldTimePacket
{
    public const PACKET_ID = 18;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(
        bool $dayTime,
        int $time,
        int $sunModY = 0,
        int $moonModY = 0
    ): Packet {

        $payload = pack(
            'CVvv',
            $dayTime ? 1 : 0,
            $time,
            $sunModY,
            $moonModY
        );

        return new Packet(
            self::PACKET_ID,
            $payload
        );
    }
}