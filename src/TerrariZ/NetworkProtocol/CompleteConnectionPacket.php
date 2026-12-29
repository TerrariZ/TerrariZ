<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketWriter;

final class CompleteConnectionPacket
{
    /*
    |--------------------------------------------------------------------------
    | Complete Connection and Spawn [49]
    |--------------------------------------------------------------------------
    |
    | Direction: Server -> Client
    |
    | Empty payload
    |
    */

    public const PACKET_ID = 49;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(): Packet
    {
        $writer = new PacketWriter();

        return $writer->toPacket(
            self::PACKET_ID
        );
    }
}