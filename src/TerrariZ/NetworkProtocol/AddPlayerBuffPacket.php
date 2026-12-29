<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

final class AddPlayerBuffPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 55;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $playerId = $reader->readByte();
        $buffType = $reader->readUInt16();
        $buffTime = $reader->readInt32();

        if ($playerId !== $client->getPlayerSlot()) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Add Player Buff ID mismatch.\n";
            }
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Add Player Buff received before player creation.\n";
            }
            return;
        }

        // Buff type 0 represents no active buff.
        if ($buffType === 0) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid player buff type: 0.\n";
            }
            return;
        }

        // Ignore buffs with no positive duration.
        if ($buffTime <= 0) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid player buff duration.\n";
            }
            return;
        }

        $player->addBuff($buffType, $buffTime);

        if ($player->hasSpawned()) {
            $server->broadcastToPlayers(
                PlayerBuffPacket::create($playerId, $player->getBuffs()),
                $client
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] Buff added for {$player->getName()}.\n";
        echo "[PLAYER] Buff ID: {$buffType}\n";
        echo "[PLAYER] Buff Time: {$buffTime}\n";
}
    }
}