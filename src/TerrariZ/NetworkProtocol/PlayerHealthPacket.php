<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class PlayerHealthPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 16;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $playerId = $reader->readByte();
        $health = $reader->readUInt16();
        $maxHealth = $reader->readUInt16();

        if ($playerId !== $client->getPlayerSlot()) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Health ID mismatch.\n";
            }
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Health received before player creation.\n";
            }
            return;
        }

        $player->setHealth($health, $maxHealth);
        
        if ($player->hasSpawned()) {
            $server->broadcastToPlayers(
                self::create($playerId, $health, $maxHealth),
                $client
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] Health updated for {$player->getName()}.\n";
        echo "[PLAYER] Health: {$health}/{$maxHealth}\n";
}
    }

    public static function create(
        int $playerId,
        int $health,
        int $maxHealth
    ): Packet {
        return new Packet(16, pack('Cvv', $playerId, $health, $maxHealth));
    }
}
