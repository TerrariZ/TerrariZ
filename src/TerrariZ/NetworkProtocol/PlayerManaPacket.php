<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class PlayerManaPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 42;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $playerId = $reader->readByte();
        $mana = $reader->readUInt16();
        $maxMana = $reader->readUInt16();

        if ($playerId !== $client->getPlayerSlot()) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Mana ID mismatch.\n";
            }
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Mana received before player creation.\n";
            }
            return;
        }

        $player->setMana($mana, $maxMana);
        
        if ($player->hasSpawned()) {
            $server->broadcastToPlayers(
                self::create($playerId, $mana, $maxMana),
                $client
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] Mana updated for {$player->getName()}.\n";
        echo "[PLAYER] Mana: {$mana}/{$maxMana}\n";
}
    }

    public static function create(
        int $playerId,
        int $mana,
        int $maxMana
    ): Packet {
        return new Packet(42, pack('Cvv', $playerId, $mana, $maxMana));
    }
}
