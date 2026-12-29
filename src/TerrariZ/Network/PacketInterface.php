<?php

declare(strict_types=1);

namespace TerrariZ\Network;

use TerrariZ\Server\Server;

interface PacketInterface
{
    /*
    |--------------------------------------------------------------------------
    | Terraria Packet Structure
    |--------------------------------------------------------------------------
    |
    | Offset | Size | Description
    | 0      | 2    | Packet length (UInt16)
    | 2      | 1    | Packet ID (UInt8)
    | 3      | ?    | Packet payload
    |
    */

    public static function getId(): int;

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void;
}
