<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class PlayerBuffPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 50;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $playerId = $reader->readByte();

        if ($playerId !== $client->getPlayerSlot()) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Buff ID mismatch.\n";
            }
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Buff received before player creation.\n";
            }
            return;
        }

        $buffs = [];

        // Read buff types until the terminating UInt16 (0).
        while (true) {
            $buffType = $reader->readUInt16();

            if ($buffType === 0) {
                break;
            }

            $buffs[] = $buffType;
        }

        // Synchronize the complete buff list.
        $player->setBuffs($buffs);

        if ($player->hasSpawned()) {
            $server->broadcastToPlayers(self::create($playerId, $buffs), $client);
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] Buffs updated for {$player->getName()}.\n";
        echo "[PLAYER] Active buffs: " . count($buffs) . "\n";
        echo "[PLAYER] Buff IDs: "
            . implode(', ', $buffs) . "\n";
    }
    }

    public static function create(int $playerId, array $buffs): Packet
    {
        $payload = pack('C', $playerId);

        foreach ($buffs as $buff) {
            if ($buff > 0 && $buff <= 65535) {
                $payload .= pack('v', $buff);
            }
        }

        return new Packet(50, $payload . pack('v', 0));
    }
}
