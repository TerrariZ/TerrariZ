<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

final class PlayerInventorySlotPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 5;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $playerId = $reader->readByte();
        $slotId = $reader->readInt16();
        $stack = $reader->readInt16();
        $prefix = $reader->readByte();
        $netId = $reader->readInt16();
        $favoritedFlags = $reader->readByte();

        if ($playerId !== $client->getPlayerSlot()) {
            echo "[WARNING] Player Inventory ID mismatch.\n";
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            echo "[WARNING] Player Inventory received before player creation.\n";
            return;
        }

        if ($slotId < 0 //|| $slotId > 259
        ) {
            echo "[WARNING] Invalid inventory slot ID: {$slotId}\n";
            return;
        }

        $player->setInventorySlot(
            $slotId,
            $stack,
            $prefix,
            $netId,
            $favoritedFlags
        );

        echo "[INVENTORY] Inventory updated for {$player->getName()}.\n";
        echo "[INVENTORY] Slot: {$slotId}\n";
        echo "[INVENTORY] Item NetID: {$netId}\n";
        echo "[INVENTORY] Stack: {$stack}\n";
        echo "[INVENTORY] Prefix: {$prefix}\n";
        echo "[INVENTORY] Favorited: " .
            (($favoritedFlags & 1) !== 0 ? 'Yes' : 'No') . "\n";
        echo "[INVENTORY] Blocked: " .
            (($favoritedFlags & 2) !== 0 ? 'Yes' : 'No') . "\n";
    }
}
