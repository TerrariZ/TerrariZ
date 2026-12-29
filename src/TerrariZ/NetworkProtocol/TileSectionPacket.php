<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;
use TerrariZ\Network\Packet;

final class TileSectionPacket
{
    /*
    |--------------------------------------------------------------------------
    | Send Section [10]
    |--------------------------------------------------------------------------
    |
    | Direction: Server -> Client
    |
    | Payload: Compressed world section data
    |
    */

    public const PACKET_ID = 10;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(
        string $sectionData
    ): Packet {

        if (strlen($sectionData) + 3 > 65535) {
            throw new RuntimeException(
                'Tile section exceeds maximum packet size.'
            );
        }

        return new Packet(
            self::PACKET_ID,
            $sectionData
        );
    }
}