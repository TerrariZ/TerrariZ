<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;
use TerrariZ\Server\ServerConfig;

final class SendPasswordPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 38;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {

        // Ensure the client is actually awaiting a password.
        if (
            $client->getState()
            !== ClientSession::STATE_AWAITING_PASSWORD
        ) {
            throw new \RuntimeException(
                'Unexpected password packet.'
            );
        }

        // Read the password supplied by the client.
        $password = $reader->readString();

        // Validate password.
        if (!hash_equals(
            ServerConfig::SERVER_PASSWORD,
            $password
        )) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[AUTH] Client #{$client->getId()} failed authentication."
                . PHP_EOL;
            }
            $server->disconnectClient(
                $client,
                'Incorrect server password.'
            );

            return;
        }

        // Authentication successful.
        $client->setState(
            ClientSession::STATE_HANDSHAKE_ACCEPTED
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[AUTH] Client #{$client->getId()} authenticated successfully."
            . PHP_EOL;
}
        // Continue the Terraria connection sequence here.
        $server->completeAuthentication($client);
    }
}