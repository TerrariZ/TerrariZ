<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketWriter;

/**
 * Item Owner [22] - Server -> Client.
 *
 * A vanilla client only collects a world item reserved for its player.
 * Player 255 represents no player reservation.
 */
final class ItemOwnerPacket
{
    public const PACKET_ID = 22;
    public const NO_OWNER = 255;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public static function create(
        int $itemId,
        int $playerId,
        float $x,
        float $y
    ): Packet
    {
        $writer = new PacketWriter();
        $writer->writeInt16($itemId)
            ->writeByte($playerId);

        // Reservation for 180 ticks, renewed by the server every second.
        // 180 is a 7-bit encoded integer: B4 01.
        $writer->writeBytes($playerId === self::NO_OWNER ? "\x00" : "\xB4\x01")
            ->writeByte(self::NO_OWNER)
            ->writeByte(0) // no individual grab delay
            ->writeFloat($x)
            ->writeFloat($y);

        return $writer->toPacket(self::PACKET_ID);
    }
}
