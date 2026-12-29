<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketWriter;
use TerrariZ\Utils\NetworkText;

final class DisconnectPacket
{
    public static function getId(): int
    {
        return 2;
    }

    public static function create(string $reason): Packet
    {
        $writer = new PacketWriter();
        NetworkText::literal($reason)->write($writer);
        return $writer->toPacket(self::getId());
    }
}
