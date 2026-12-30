<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;
use TerrariZ\NetworkProtocol\FinishedConnectingPacket;
use TerrariZ\Network\Packet;
use TerrariZ\Player\Player;
use TerrariZ\Event\Player\PlayerJoinEvent;

final class SpawnPlayerPacket implements PacketInterface
{
    public const PACKET_ID = 12;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {

        $playerId = $reader->readByte();
        $spawnX = $reader->readInt16();
        $spawnY = $reader->readInt16();
        $respawnTime = $reader->readInt32();
        $pveDeaths = $reader->readInt16();
        $pvpDeaths = $reader->readInt16();
        $team = $reader->readByte();
        $spawnContext = $reader->readByte();

        if ($playerId !== $client->getPlayerSlot()) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Player Spawn ID mismatch.\n";
            }
            return;
        }

        if (
            !in_array($client->getState(), [
                ClientSession::STATE_AUTHENTICATED,
                ClientSession::STATE_PLAYING,
            ], true)
        ) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Unauthenticated spawn request.\n";
            }
            return;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Spawn received before player creation.\n";
            }
            return;
        }

        $world = $server->getWorld();

        if ($spawnX === -1 && $spawnY === -1) {

            $spawnX = $world->metadata->spawnX;
            $spawnY = $world->metadata->spawnY;
        }

        if (
            $spawnX < 0
            || $spawnY < 0
            || $spawnX >= $world->metadata->width
            || $spawnY >= $world->metadata->height
        ) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid player spawn coordinates.\n";
            }
            return;
        }

        $contexts = [
            0 => 'Revive From Death',
            1 => 'Spawning Into World',
            2 => 'Recall From Item',
            3 => 'Team Swap',
        ];

        if (!isset($contexts[$spawnContext])) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid spawn context.\n";
            }
            return;
        }

        $initialSpawn = !$player->hasSpawned();

        if ($initialSpawn && $spawnContext !== 1) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid initial spawn context.\n";
            }
            return;
        }

        $player->setSpawnInfo(
            $spawnX,
            $spawnY,
            $respawnTime,
            $pveDeaths,
            $pvpDeaths,
            $team,
            $spawnContext
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] {$player->getName()} spawned.\n";
        echo "[PLAYER] Spawn X: {$spawnX}\n";
        echo "[PLAYER] Spawn Y: {$spawnY}\n";
        echo "[PLAYER] Respawn Time: {$respawnTime}\n";
        echo "[PLAYER] PvE Deaths: {$pveDeaths}\n";
        echo "[PLAYER] PvP Deaths: {$pvpDeaths}\n";
        echo "[PLAYER] Team: {$team}\n";
        echo "[PLAYER] Context: {$contexts[$spawnContext]}\n";
}
        if ($initialSpawn) {
            $client->setState(ClientSession::STATE_PLAYING);
            $client->queuePacket(FinishedConnectingPacket::create());

            $server->synchronizePlayerJoin($client);

            $event = new PlayerJoinEvent($player, $client);
$server->getEventManager()->dispatch($event);

if ($event->getMessage() !== null) {
    $server->broadcastToPlayers(NetModulePacket::createChat(
        NetModulePacket::SERVER_AUTHOR,
        $event->getMessage(),
        255, 85, 255
    ));
}

        } else {
            $server->broadcastToPlayers(self::create($player, $spawnContext), $client);
            $server->updatePlayerMovement($client, PlayerMovementPacket::createInitial($player));
        }
    }

    public static function create(
    Player $player,
    int $context = 1
): Packet {

    $payload = pack(
        'CvvVvvCC',
        $player->getId(),
        $player->getSpawnX(),
        $player->getSpawnY(),
        $player->getRespawnTime(),
        $player->getPveDeaths(),
        $player->getPvpDeaths(),
        $player->getTeam(),
        $context
    );

    return new Packet(
        self::PACKET_ID,
        $payload
    );
}
}