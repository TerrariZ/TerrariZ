<?php

declare(strict_types=1);

namespace TerrariZ\Network;

use Socket;
use RuntimeException;
use Throwable;
use TerrariZ\Command\CommandManager;
use TerrariZ\Command\ConsoleManager;
use TerrariZ\NetworkProtocol\PingPacket;
use TerrariZ\Server\Server;
use TerrariZ\Server\ServerConfig;
use TerrariZ\Event\Server\ServerStopEvent;
use TerrariZ\NetworkProtocol\WorldTimePacket;

use TerrariZ\NetworkProtocol\DisconnectPacket;


final class NetworkManager
{
    private const PING_INTERVAL = 2.0;
    private const PING_RESPONSE_WINDOW = 30.0;
    private const LOGIN_IDLE_TIMEOUT = 120.0;
    private const PLAYING_IDLE_TIMEOUT = 90.0;
    private const CLOSE_FLUSH_TIMEOUT = 15.0;

    private Socket $listener;

    /** @var array<int, ClientSession> */
    private array $clients = [];

    /**
     * Per-socket heartbeat and connection activity.
     * @var array<int, array{
     *     lastReceivedAt: float,
     *     lastPingAt: float,
     *     pendingPingAt: ?float,
     *     pingConfirmed: bool,
     *     pingWarningLogged: bool,
     *     closingSince: ?float
     * }>
     */
    private array $activity = [];

    private bool $running = false;
    private ?ConsoleManager $console = null;

    private int $nextClientId = 1;

    public function __construct(
        private readonly Server $server
    ) {}

    public function start(): void
    {
        $this->createListener();

        $this->running = true;

        echo "[NETWORK] Listening on "
            . ServerConfig::SERVER_IP
            . ':'
            . ServerConfig::SERVER_PORT
            . PHP_EOL;
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
    echo "[NETWORK] Protocol: "
            . ServerConfig::GAME_VERSION
            . PHP_EOL;

        echo "[NETWORK] Waiting for clients..."
            . PHP_EOL;

}
        
        try {
            try {
                $this->console = new ConsoleManager($this->server->getCommandManager());
            } catch (Throwable $exception) {
                echo "[CONSOLE] Disabled: " . $exception->getMessage() . PHP_EOL;
            }
            $this->mainLoop();
        } finally {
            $this->shutdown();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Create listening socket
    |--------------------------------------------------------------------------
    */

    private function createListener(): void
    {
        $socket = socket_create(
            AF_INET,
            SOCK_STREAM,
            SOL_TCP
        );

        if ($socket === false) {
            throw new RuntimeException(
                'Failed to create socket: '
                . socket_strerror(socket_last_error())
            );
        }

        $this->listener = $socket;

        socket_set_option(
            $socket,
            SOL_SOCKET,
            SO_REUSEADDR,
            1
        );

        if (!socket_bind(
            $socket,
            ServerConfig::SERVER_IP,
            ServerConfig::SERVER_PORT
        )) {
            throw new RuntimeException(
                'Failed to bind socket: '
                . socket_strerror(
                    socket_last_error($socket)
                )
            );
        }

        if (!socket_listen(
            $socket,
            ServerConfig::MAX_PLAYERS
        )) {
            throw new RuntimeException(
                'Failed to listen: '
                . socket_strerror(
                    socket_last_error($socket)
                )
            );
        }

        socket_set_nonblock($socket);
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[NETWORK] TCP socket created."
            . PHP_EOL;
    }
    }

    /*
    |--------------------------------------------------------------------------
    | Main event loop
    |--------------------------------------------------------------------------
    */

    private function mainLoop(): void
    {
        while ($this->running) {

            $read = [$this->listener];

            $write = [];

            $except = null;

            foreach ($this->clients as $client) {

                if (!$client->isClosing()) {
                    $read[] = $client->getSocket();
                }

                if ($client->hasOutgoingData()) {
                    $write[] = $client->getSocket();
                }
            }

            /*
             * Wait until a socket becomes ready.
             * Timeout: 50 milliseconds for console/timer responsiveness.
             */

            $changed = @socket_select(
                $read,
                $write,
                $except,
                0,
                50000
            );

            if ($changed === false) {
                echo "[NETWORK] Select error: "
                    . socket_strerror(
                        socket_last_error()
                    )
                    . PHP_EOL;

                socket_clear_error();

                usleep(10000);

                continue;
            }

            // A select timeout is also an opportunity to service timers.

            /*
             * Handle readable sockets.
             */

            foreach ($read as $socket) {

                if ($socket === $this->listener) {
                    $this->acceptClient();

                    continue;
                }

                $id = spl_object_id($socket);

                if (isset($this->clients[$id])) {
                    $this->readClient(
                        $this->clients[$id]
                    );
                }
            }

            /*
             * Handle writable sockets.
             */

            foreach ($write as $socket) {

                $id = spl_object_id($socket);

                if (isset($this->clients[$id])) {
                    $this->writeClient(
                        $this->clients[$id]
                    );
                }
            }

            $this->server->getItemManager()->tick();
            $this->maintainConnections();

            if ($this->console?->poll()) {
                $this->stop();
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Accept a new client
    |--------------------------------------------------------------------------
    */

    private function acceptClient(): void
    {
        $socket = @socket_accept(
            $this->listener
        );

        if ($socket === false) {
            return;
        }

        if (
            count($this->clients)
            >= ServerConfig::MAX_PLAYERS
        ) {
            socket_close($socket);

            return;
        }

        socket_set_nonblock($socket);

        // Enable operating-system TCP keepalive on this accepted socket.
        if (!@socket_set_option($socket, SOL_SOCKET, SO_KEEPALIVE, 1)) {
            echo "[NETWORK] Unable to enable TCP keepalive."
                . PHP_EOL;
        }

        $address = 'Unknown';
        $port = 0;

        socket_getpeername(
            $socket,
            $address,
            $port
        );

        $client = new ClientSession(
            $this->nextClientId++,
            $socket,
            $address . ':' . $port
        );

        $id = spl_object_id($socket);
        $now = self::now();

        $this->clients[$id] = $client;
        $this->activity[$id] = [
            'lastReceivedAt' => $now,
            'lastPingAt' => $now,
            'pendingPingAt' => null,
            'pingConfirmed' => false,
            'pingWarningLogged' => false,
            'closingSince' => null,
        ];
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[CONNECT] Client #"
            . $client->getId()
            . " | "
            . $client->getAddress()
            . PHP_EOL;
    }
    }

    /*
    |--------------------------------------------------------------------------
    | Read client data
    |--------------------------------------------------------------------------
    */

    private function readClient(
        ClientSession $client
    ): void {
        $socket = $client->getSocket();

        $data = '';

        $bytes = @socket_recv(
            $socket,
            $data,
            ServerConfig::READ_SIZE,
            0
        );

        if ($bytes === false) {

            $error = socket_last_error($socket);

            if ($this->isTemporaryError($error)) {
                return;
            }

            $this->disconnectClient(
                $client,
                socket_strerror($error)
            );

            return;
        }

        // Zero bytes means the client disconnected.

        if ($bytes === 0) {
            $this->disconnectClient(
                $client,
                'Connection closed'
            );

            return;
        }

        try {

            $buffer = $client->getBuffer();

            $buffer->append($data);

            if (
                $buffer->getBufferedLength()
                > ServerConfig::MAX_BUFFER_SIZE
            ) {
                throw new RuntimeException(
                    'Receive buffer exceeded limit.'
                );
            }

            /*
             * A single TCP read may contain multiple packets.
             */

            while (
                ($packet = $buffer->nextPacket())
                !== null
            ) {
                $this->server->handlePacket(
                    $packet,
                    $client
                );

                $this->recordReceivedPacket($client, $packet);

                if ($client->isClosing()) {
                    break;
                }
            }

            if (
                $client->isClosing()
                && !$client->hasOutgoingData()
            ) {
                $this->disconnectClient(
                    $client,
                    'Session closed'
                );
            }

        } catch (Throwable $exception) {
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[CLIENT ERROR] Client #"
                . $client->getId()
                . ' | '
                . $exception->getMessage()
                . PHP_EOL;
}
            $this->disconnectClient(
                $client,
                'Invalid network data'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Write queued data to client
    |--------------------------------------------------------------------------
    */

    private function writeClient(
        ClientSession $client
    ): void {
        $socket = $client->getSocket();

        $data = $client->getOutgoingData();

        if ($data === '') {
            return;
        }

        $written = @socket_write(
            $socket,
            $data,
            strlen($data)
        );

        if ($written === false) {

            $error = socket_last_error($socket);

            if ($this->isTemporaryError($error)) {
                return;
            }

            $this->disconnectClient(
                $client,
                socket_strerror($error)
            );

            return;
        }

        if ($written === 0) {
            $this->disconnectClient(
                $client,
                'Unable to write'
            );

            return;
        }

        // Preserve any bytes that were not sent.

        $client->consumeOutgoingData($written);

        if (
            !$client->hasOutgoingData()
            && $client->isClosing()
        ) {
            $this->disconnectClient(
                $client,
                'Response sent'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Disconnect client
    |--------------------------------------------------------------------------
    */

    private function disconnectClient(
        ClientSession $client,
        string $reason
    ): void {
        $socket = $client->getSocket();

        $id = spl_object_id($socket);

        if (!isset($this->clients[$id])) {
            return;
        }

        // Release the world player slot on every disconnect path.
        unset($this->clients[$id], $this->activity[$id]);

        try {
            $this->server->releasePlayerSlot($client);
        } finally {
            @socket_shutdown($socket);
            socket_close($socket);
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[DISCONNECT] Client #"
            . $client->getId()
            . ' | '
            . $reason
            . PHP_EOL;
    }
    }

    /*
    |--------------------------------------------------------------------------
    | Connection maintenance and heartbeat
    |--------------------------------------------------------------------------
    */

    private static function now(): float
    {
        return hrtime(true) / 1_000_000_000;
    }

    private function recordReceivedPacket(
        ClientSession $client,
        string $frame
    ): void {
        $id = spl_object_id($client->getSocket());

        if (!isset($this->activity[$id])) {
            return;
        }

        $now = self::now();
        $this->activity[$id]['lastReceivedAt'] = $now;

        // An empty #154 received after our probe is a candidate reply.
        if (
            strlen($frame) !== 3
            || ord($frame[2]) !== PingPacket::getId()
        ) {
            return;
        }

        $pending = $this->activity[$id]['pendingPingAt'];

        if (
            $pending === null
            || $now - $pending > self::PING_RESPONSE_WINDOW
        ) {
            return;
        }

        $this->activity[$id]['pendingPingAt'] = null;
        $this->activity[$id]['pingConfirmed'] = true;
        $this->activity[$id]['pingWarningLogged'] = false;

        // Includes any local socket queue delay; not a precise wire RTT.
        $latency = round(($now - $pending) * 1000, 1);

        if (ServerConfig::DEBUG_MODE) {
            echo "[PING] Client #{$client->getId()}"
                . " | Approximate RTT: {$latency} ms"
                . PHP_EOL;
        }
    }

    private function maintainConnections(): void
    {
        $now = self::now();

        foreach ($this->clients as $id => $client) {

            $activity = $this->activity[$id];

            if ($client->isClosing()) {

                if (!$client->hasOutgoingData()) {
                    $this->disconnectClient($client, 'Session closed');
                    continue;
                }

                $closingSince = $activity['closingSince'] ?? $now;
                $this->activity[$id]['closingSince'] = $closingSince;

                if ($now - $closingSince >= self::CLOSE_FLUSH_TIMEOUT) {
                    $this->disconnectClient($client, 'Close flush timed out');
                }

                continue;
            }

            $idleFor = $now - $activity['lastReceivedAt'];
            $player = $client->getPlayer();
            $spawned = $player !== null && $player->hasSpawned();

            // A client still connecting must continue making progress.
            if (!$spawned) {
                if ($idleFor >= self::LOGIN_IDLE_TIMEOUT) {
                    $this->disconnectClient($client, 'Login timed out');
                }

                continue;
            }

            // Only enforce a gameplay idle timeout after this client
            // has demonstrated that it responds to our #154 probes.
            if (
                $activity['pingConfirmed']
                && $idleFor >= self::PLAYING_IDLE_TIMEOUT
            ) {
                $this->disconnectClient($client, 'Connection timed out');
                continue;
            }

            $pending = $activity['pendingPingAt'];

            if ($pending !== null) {

                if ($now - $pending < self::PING_RESPONSE_WINDOW) {
                    continue;
                }

                $this->activity[$id]['pendingPingAt'] = null;

                if (!$activity['pingWarningLogged']) {
                    echo "[PING] Client #{$client->getId()}"
                        . " | No matching reply; continuing to monitor activity."
                        . PHP_EOL;

                    $this->activity[$id]['pingWarningLogged'] = true;
                }
            }

            if ($now - $activity['lastPingAt'] < self::PING_INTERVAL) {
    continue;
}

if ($client->hasOutgoingData()) {
    continue;
}

$clock = $this->server
    ->getWorldClock()
    ->getSnapshot();

$client->queuePacket(
    WorldTimePacket::create(
        $clock['dayTime'],
        $clock['time']
    )
);

$this->activity[$id]['lastPingAt'] = $now;
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
echo "[SYNC] Sent world time to client #"

    . $client->getId()
    . PHP_EOL;
}

            // Avoid adding a ping behind an existing outgoing backlog.
            if ($client->hasOutgoingData()) {
                continue;
            }

            try {
                $client->queuePacket(PingPacket::create());
                $this->activity[$id]['pendingPingAt'] = $now;
                $this->activity[$id]['lastPingAt'] = $now;
            } catch (Throwable $exception) {
                echo "[CLIENT ERROR] Client #{$client->getId()} | "
                    . $exception->getMessage()
                    . PHP_EOL;

                $this->disconnectClient($client, 'Unable to queue heartbeat');
            }
        }
    }

    private function isTemporaryError(
        int $error
    ): bool {
        return in_array(
            $error,
            [
                SOCKET_EAGAIN,
                SOCKET_EWOULDBLOCK,
                SOCKET_EINTR
            ],
            true
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Shutdown
    |--------------------------------------------------------------------------
    */

    public function stop(): void
    {
        $this->running = false;
    }

    private function shutdown(): void
{
    echo "[SERVER] Shutting down..." . PHP_EOL;

    // Dispatch the shutdown event.
    $event = new ServerStopEvent($this->server);
    $this->server->getEventManager()->dispatch($event);

    $this->console?->close();

    // Stop accepting new connections.
    if (isset($this->listener)) {
        socket_close($this->listener);
    }

    // Queue a disconnect packet for every connected client.
    foreach ($this->clients as $client) {
        if ($client->isClosing()) {
            continue;
        }

        try {
            $client->queuePacket(
                DisconnectPacket::create('Server Stopped')
            );

            $client->closeAfterFlush();

        } catch (Throwable $exception) {
            $this->disconnectClient(
                $client,
                'Server Stopped'
            );
        }
    }

    echo "[NETWORK] Disconnecting clients..." . PHP_EOL;

    // Allow up to three seconds to transmit queued packets.
    $deadline = self::now() + 3.0;

    while ($this->clients !== [] && self::now() < $deadline) {

        $read = null;
        $write = [];
        $except = null;

        foreach ($this->clients as $client) {
            if ($client->hasOutgoingData()) {
                $write[] = $client->getSocket();
            } else {
                $this->disconnectClient(
                    $client,
                    'Server Stopped'
                );
            }
        }

        if ($write === []) {
            break;
        }

        $changed = @socket_select(
            $read,
            $write,
            $except,
            0,
            50000
        );

        if ($changed === false) {
            break;
        }

        foreach ($write as $socket) {

            $id = spl_object_id($socket);

            if (isset($this->clients[$id])) {
                $this->writeClient($this->clients[$id]);
            }
        }
    }

    // Force-close any remaining unresponsive connections.
    foreach ($this->clients as $client) {
        $this->disconnectClient(
            $client,
            'Shutdown timed out'
        );
    }

    echo "[NETWORK] All clients disconnected." . PHP_EOL;
    echo "[NETWORK] Network stopped." . PHP_EOL;
}
}