<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketWriter;
use TerrariZ\Utils\NetworkText;

final class StatusPacket
{
    /*
    |--------------------------------------------------------------------------
    | Status [9]
    |--------------------------------------------------------------------------
    |
    | Direction: Server -> Client
    |
    | Int32: Status Maximum
    | NetworkText: Status Text
    | Byte: Status Text Flags
    |
    */

    public const PACKET_ID = 9;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(
        int $statusMax,
        string $message,
        int $flags = 0
    ): Packet {

        $writer = new PacketWriter();

        $writer->writeInt32($statusMax);

        NetworkText::literal($message)->write($writer);

        $writer->writeByte($flags);

        return $writer->toPacket(
            self::PACKET_ID
        );
    }
}