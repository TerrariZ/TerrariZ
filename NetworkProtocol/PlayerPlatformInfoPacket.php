<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

final class PlayerPlatformInfoPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 164;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $playerId = $reader->readByte();
        $platformId = $reader->readByte();
        $platformIdentifier = $reader->readString();
        $isHost = $reader->readBool();

        if ($playerId !== $client->getPlayerSlot()) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Platform ID mismatch.\n";
            }
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Platform Info received before player creation.\n";
            }
            return;
        }

        $platforms = [
            0 => 'None',
            1 => 'Stadia',
            2 => 'Xbox',
            3 => 'PlayStation',
            4 => 'Editor',
            5 => 'Nintendo',
            6 => 'Steam',
            7 => 'Game Center',
            8 => 'Google',
            9 => 'Unknown PC',
            10 => 'Unknown Mobile',
            11 => 'Unknown Console',
        ];

        $platformName = $platforms[$platformId] ?? 'Unrecognised';

        $player->setPlatformInfo(
            $platformId,
            $platformIdentifier,
            $isHost
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] Platform information updated for {$player->getName()}.\n";
        echo "[PLAYER] Platform: {$platformName} ({$platformId})\n";
        echo "[PLAYER] Platform Identifier: {$platformIdentifier}\n";
        echo "[PLAYER] Is Host: " . ($isHost ? 'Yes' : 'No') . "\n";
}
    }
}