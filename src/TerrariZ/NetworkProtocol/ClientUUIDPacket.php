<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

final class ClientUUIDPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 68;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        $uuid = $reader->readString();

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Client UUID received before player creation.\n";
            }
            return;
        }

        if (!preg_match(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i',
            $uuid
        )) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid client UUID received.\n";
            }
            return;
        }

        $player->setUuid($uuid);
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] Client UUID received for {$player->getName()}.\n";
        echo "[PLAYER] UUID: {$uuid}\n";
}
    }
}
