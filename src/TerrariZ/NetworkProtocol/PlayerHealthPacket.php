<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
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
            echo "[WARNING] Player Health ID mismatch.\n";
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            echo "[WARNING] Player Health received before player creation.\n";
            return;
        }

        $player->setHealth($health, $maxHealth);

        echo "[PLAYER] Health updated for {$player->getName()}.\n";
        echo "[PLAYER] Health: {$health}/{$maxHealth}\n";
    }
}
