<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\PacketWriter;
use TerrariZ\Network\Packet;

use TerrariZ\Utils\NetworkText;

use TerrariZ\Server\ServerConfig;
use TerrariZ\Server\Server;

final class ConnectRequestPacket
    implements PacketInterface
{
    /*
    |--------------------------------------------------------------------------
    | Connect Request [1]
    |--------------------------------------------------------------------------
    |
    | Direction: Client -> Server
    |
    | String: "Terraria" + Main.curRelease
    |
    */

    public const PACKET_ID = 1;

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if (
            $client->getState()
            !== ClientSession::STATE_CONNECTED
        ) {
            throw new \RuntimeException(
                'Duplicate handshake.'
            );
        }

        /*
         * Read the version supplied by Terraria.
         */

        $clientVersion = $reader->readString();

        $expectedVersion =
            $server->getGameVersion();
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[HANDSHAKE] Client #"
            . $client->getId()
            . " requested {$clientVersion}"
            . PHP_EOL;
}
        /*
         * Validate the protocol version.
         */

        if ($clientVersion !== $expectedVersion) {
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[HANDSHAKE] Incompatible client."
                . PHP_EOL;

            echo "[HANDSHAKE] Expected: "
                . $expectedVersion
                . PHP_EOL;

            echo "[HANDSHAKE] Received: "
                . $clientVersion
                . PHP_EOL;
}
            $writer = new PacketWriter();

$message = NetworkText::literal(
    'Incompatible Terraria version. '
    . 'Server requires '
    . $expectedVersion
);

$message->write($writer);

            /*
             * Disconnect packet (2).
             * Assuming the standard string payload.
             */

            $client->queuePacket(
                $writer->toPacket(2)
            );

            $client->closeAfterFlush();

            return;
        }

        /*
         * Mark the handshake as accepted.
         */

        $client->setState(
            ClientSession::STATE_HANDSHAKE_ACCEPTED
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[HANDSHAKE] Client #"
            . $client->getId()
            . " accepted!"
            . PHP_EOL;

        echo "[HANDSHAKE] Protocol "
            . $server->getProtocolVersion()
            . " validated."
            . PHP_EOL;

        echo "[HANDSHAKE] Client #{$client->getId()} accepted!"
    . PHP_EOL;
}
// Check whether password authentication is enabled.
if (
    ServerConfig::PASSWORD_ENABLED
    && ServerConfig::SERVER_PASSWORD !== ''
) {
    $client->setState(
        ClientSession::STATE_AWAITING_PASSWORD
    );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
    echo "[AUTH] Requesting password from client #{$client->getId()}."
        . PHP_EOL;
}
 
$client->queuePacket(
        new Packet(37, '')
    );

    return;
}

// No password required.
$client->setState(
    ClientSession::STATE_HANDSHAKE_ACCEPTED
);
    }
}