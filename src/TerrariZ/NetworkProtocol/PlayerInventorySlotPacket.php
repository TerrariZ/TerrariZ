<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;
use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;
use TerrariZ\Server\ServerConfig;

final class PlayerInventorySlotPacket implements PacketInterface
{
    public const PACKET_ID = 5;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    // Main inventory, armour, dyes and visible miscellaneous equipment.
    // Do not send personal banks or storage slots to other players.
    public static function isPublicSlot(int $slot): bool
    {
        return $slot >= 0 && $slot <= 98;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() !== 9) {
            throw new RuntimeException('Invalid inventory slot payload.');
        }

        $playerId = $reader->readByte();
        $slot = $reader->readInt16();
        $stack = $reader->readInt16();
        $prefix = $reader->readByte();
        $netId = $reader->readInt16();
        $flags = $reader->readByte();

        $player = $client->getPlayer();
        if ($player === null || $playerId !== $client->getPlayerSlot()) {
            return;
        }

        // Protocol 329 has been observed using slots up to 989.
        // Keep a bounded compatibility range until the full slot map is verified.
        if ($slot < 0 || $slot > 4095 || $stack < 0) {
            return;
        }

        if ($netId === 0 || $stack === 0) {
            $stack = 0;
            $netId = 0;
            $prefix = 0;
        }

        $old = $player->getInventorySlot($slot);
        $player->setInventorySlot($slot, $stack, $prefix, $netId, $flags);

        if ($old === $player->getInventorySlot($slot)) {
            return;
        }

        if ($player->hasSpawned() && self::isPublicSlot($slot)) {
            $server->broadcastToPlayers(
                self::create($playerId, $slot, $stack, $prefix, $netId, $flags),
                $client
            );
        }

        if (ServerConfig::DEBUG_MODE && $player->hasSpawned()) {
            echo "[INVENTORY] {$player->getName()} | Slot {$slot} | Item {$netId} x{$stack}\n";
        }
    }

    public static function create(
        int $playerId,
        int $slot,
        int $stack,
        int $prefix,
        int $netId,
        int $flags = 0
    ): Packet {
        return new Packet(
            self::PACKET_ID,
            pack('CvvCvC', $playerId, $slot, $stack, $prefix, $netId, $flags)
        );
    }
}
