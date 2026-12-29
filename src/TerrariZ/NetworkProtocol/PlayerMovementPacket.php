<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Player\Player;
use TerrariZ\Server\Server;

final class PlayerMovementPacket implements PacketInterface
{
    public const PACKET_ID = 13;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {

        $payload = $reader->readBytes($reader->remaining());

        if (strlen($payload) < 14) {
            return;
        }

        $playerId = ord($payload[0]);

        if ($playerId !== $client->getPlayerSlot()) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player movement ID mismatch.\n";
            }
            return;
        }

        $player = $client->getPlayer();

        if ($player === null || !$player->hasSpawned()) {
            return;
        }

        $info1 = ord($payload[2]);
        $info2 = ord($payload[3]);
        $info3 = ord($payload[4]);

        // Validate optional movement data.
        $expectedLength = 14;

        if (($info1 & 4) !== 0) {
            $expectedLength += 8;
        }

        if (($info1 & 128) !== 0) {
            $expectedLength += 2;
        }

        if (($info2 & 64) !== 0) {
            $expectedLength += 16;
        }

        if (($info3 & 32) !== 0) {
            $expectedLength += 8;
        }

        if (strlen($payload) !== $expectedLength) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid movement packet length.\n";
            }
            return;
        }

        $position = unpack(
            'gx/gy',
            $payload,
            6
        );

        $x = $position['x'];
        $y = $position['y'];

        if (!is_finite($x) || !is_finite($y)) {
            return;
        }

        $world = $server->getWorld();

        if ($x < 0 || $y < 0 || $x >= $world->getWidth() * 16 || $y >= $world->getHeight() * 16) {
            return;
        }

        if (($info1 & 4) !== 0) {
            $velocity = unpack('gx/gy', $payload, 14);
            if (!is_finite($velocity['x']) || !is_finite($velocity['y'])) {
                return;
            }
        }

        $selectedItem = ord($payload[5]);
        if ($selectedItem > 58) {
            return;
        }
        $player->setSelectedItem($selectedItem);

        // Store the player's current position.
        $player->setPosition($x, $y);

        // Relay the validated movement packet unchanged.
        $server->updatePlayerMovement(
            $client,
            new Packet(
                self::PACKET_ID,
                $payload
            )
        );
    }

    public static function createInitial(
        Player $player
    ): Packet {

        $payload = pack(
            'CCCCCCgg',
            $player->getId(),
            0x40, // Facing right.
            0x10, // Normal gravity.
            0,
            0,
            $player->getSelectedItem(),
            $player->getPositionX(),
            $player->getPositionY()
        );

        return new Packet(
            self::PACKET_ID,
            $payload
        );
    }
}