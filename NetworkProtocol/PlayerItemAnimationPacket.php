<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Server\Server;

final class PlayerItemAnimationPacket implements PacketInterface
{
    public const PACKET_ID = 41;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() !== 9) {
            throw new RuntimeException(
                'Invalid Player Item Animation payload.'
            );
        }

        $playerId = $reader->readByte();

        $rotation = $reader->readFloat();

        $animation = $reader->readInt16();
        $animationMax = $reader->readInt16();

        $player = $client->getPlayer();

        if (
            $playerId !== $client->getPlayerSlot()
            || $client->isClosing()
            || $player === null
            || !$player->hasSpawned()
        ) {
            return;
        }

        if (
            !is_finite($rotation)
            || $animation < 0
            || $animationMax < 0
        ) {
            return;
        }

        // Refresh the remote held slot before its animation packet.
        // Movement already synchronizes selectedItem and use controls.
        if ($animation > 0) {
            $server->synchronizeHeldItem($client);
        }

        // Relay the animation only to other spawned players.
        $server->broadcastToPlayers(
            self::create(
                $playerId,
                $rotation,
                $animation,
                $animationMax
            ),
            $client
        );
    }

    public static function create(
        int $playerId,
        float $rotation,
        int $animation,
        int $animationMax
    ): Packet {
        return new Packet(
            self::PACKET_ID,
            pack(
                'Cgvv',
                $playerId,
                $rotation,
                $animation,
                $animationMax
            )
        );
    }
}
