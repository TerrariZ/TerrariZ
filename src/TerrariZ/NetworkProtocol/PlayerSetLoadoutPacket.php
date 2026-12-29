<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Player\Player;
use TerrariZ\Server\Server;
use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;

use RuntimeException;

final class PlayerSetLoadoutPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 147;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $playerId = $reader->readByte();
        $loadoutId = $reader->readByte();
        $accessoryVisibility = $reader->readUInt16();

        // Prevent a client from modifying another player.
        if ($playerId !== $client->getPlayerSlot()) {
            return;
        }

        // Retrieve the authenticated player.
        $player = $client->getPlayer();

        if ($player === null) {
            return;
        }

        // Terraria supports three loadouts:
        // 0 = First loadout
        // 1 = Second loadout
        // 2 = Third loadout
        if ($loadoutId < 0 || $loadoutId > 2) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[LOADOUT] Invalid loadout ID {$loadoutId} "
                . "from player {$playerId}.\n";
            }
            return;
        }

        // Update player state.
        $player->setLoadout(
            $loadoutId,
            $accessoryVisibility
        );

        if ($player->hasSpawned()) {
            $server->broadcastToPlayers(self::create(
                $playerId, $loadoutId, $accessoryVisibility
            ), $client);
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[LOADOUT] Player {$playerId} "
            . "switched to loadout {$loadoutId} "
            . "| Accessory visibility: "
            . "{$accessoryVisibility}\n";
}
        if ($reader->remaining() !== 0) {
             throw new RuntimeException('Unexpected trailing data in PlayerSetLoadoutPacket.');
        }
    }

    public static function create(int $playerId, int $loadoutId, int $visibility): Packet
    {
        return new Packet(147, pack('CCv', $playerId, $loadoutId, $visibility));
    }
}
