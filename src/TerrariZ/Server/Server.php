<?php

declare(strict_types=1);

namespace TerrariZ\Server;

use RuntimeException;

use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\PacketRegistry;
use TerrariZ\Network\ClientSession;

use TerrariZ\World\WorldClock;
use TerrariZ\NetworkProtocol\ConnectRequestPacket;
use TerrariZ\NetworkProtocol\SendPasswordPacket;
use TerrariZ\NetworkProtocol\PlayerInfoPacket;
use TerrariZ\NetworkProtocol\PlayerHealthPacket;
use TerrariZ\NetworkProtocol\PlayerManaPacket;
use TerrariZ\NetworkProtocol\PlayerBuffPacket;
use TerrariZ\NetworkProtocol\AddPlayerBuffPacket;
use TerrariZ\NetworkProtocol\ClientUUIDPacket;
use TerrariZ\NetworkProtocol\PlayerSetLoadoutPacket;
use TerrariZ\NetworkProtocol\PlayerPlatformInfoPacket;
use TerrariZ\NetworkProtocol\PlayerInventorySlotPacket;
use TerrariZ\NetworkProtocol\RequestEssentialTilesPacket;
use TerrariZ\NetworkProtocol\StatusPacket;
use TerrariZ\NetworkProtocol\CompleteConnectionPacket;
use TerrariZ\NetworkProtocol\SpawnPlayerPacket;
use TerrariZ\NetworkProtocol\FinishedConnectingPacket;
use TerrariZ\NetworkProtocol\PingPacket;
use TerrariZ\World\World;
use TerrariZ\NetworkProtocol\TileSectionPacket;
use TerrariZ\World\WorldSectionEncoder;
use TerrariZ\NetworkProtocol\RequestWorldDataPacket;
use TerrariZ\NetworkProtocol\PlayerActivePacket;
use TerrariZ\NetworkProtocol\PlayerMovementPacket;

final class Server
{
    private PacketRegistry $packetRegistry;
    private readonly World $world;

    private WorldClock $worldClock;

    /** @var array<int, array> */
private array $essentialTileRequests = [];

    /** @var array<int, ClientSession> */
    private array $playerSlots = [];

    public function __construct()
{
    echo "[SERVER] Initialising TerrariZ..."
        . PHP_EOL;

    // Load the world before accepting connections.
    $worldPath = \TERRARIZ_ROOT
        . DIRECTORY_SEPARATOR
        . ServerConfig::WORLD_FILE;

    $this->world = World::load($worldPath);

    $state = $this->world->metadata->worldState;

$this->worldClock = new WorldClock(
    $state['dayTime'],
    $state['time']
);

echo "[WORLD] World clock initialized."
    . PHP_EOL;

    $this->packetRegistry = new PacketRegistry();

    $this->registerPackets();

    echo "[SERVER] Registered "
        . $this->packetRegistry->count()
        . " packet handlers."
        . PHP_EOL;

    echo "[SERVER] Initialisation complete."
        . PHP_EOL;


}
    
    /*
    |--------------------------------------------------------------------------
    | Register packets
    |--------------------------------------------------------------------------
    */

    private function registerPackets(): void
    {
        $this->packetRegistry->register(
            new ConnectRequestPacket()
        );
        $this->packetRegistry->register(
        new SendPasswordPacket()
        );
        $this->packetRegistry->register(
        new PlayerInfoPacket()
        );
        $this->packetRegistry->register(
        new PlayerHealthPacket()
        );
        $this->packetRegistry->register(
        new PlayerManaPacket()
        );
        $this->packetRegistry->register(
        new ClientUUIDPacket()
        );
        $this->packetRegistry->register(
        new PlayerBuffPacket()
        );
        $this->packetRegistry->register(
        new AddPlayerBuffPacket()
        );
        $this->packetRegistry->register(
        new PlayerSetLoadoutPacket()
        );
        $this->packetRegistry->register(
        new PlayerPlatformInfoPacket()
        );
        $this->packetRegistry->register(
        new PlayerInventorySlotPacket()
        );
        $this->packetRegistry->register(
        new RequestWorldDataPacket()
        );
        $this->packetRegistry->register(
        new RequestEssentialTilesPacket()
        );
        $this->packetRegistry->register(
        new SpawnPlayerPacket()
        );
        $this->packetRegistry->register(
        new PingPacket()
        );
        $this->packetRegistry->register(
        new PlayerMovementPacket()
        );

    }
private function allocatePlayerSlot(
    ClientSession $client
): ?int {

    for ($slot = 0; $slot < ServerConfig::MAX_PLAYERS; $slot++) {

        if (!isset($this->playerSlots[$slot])) {

            $this->playerSlots[$slot] = $client;

            $client->setPlayerSlot($slot);

            echo "[SLOT] Assigned player slot {$slot} to client #"
                . $client->getId()
                . PHP_EOL;

            return $slot;
        }
    }

    return null;
}
    /*
    |--------------------------------------------------------------------------
    | Handle incoming packet
    |--------------------------------------------------------------------------
    */

    public function handlePacket(
        string $data,
        ClientSession $client
    ): void {
        $packet = Packet::decode($data);

        if (ServerConfig::LOG_PACKETS) {

            echo "[RECV] Client #"
                . $client->getId()
                . " | Packet: {$packet->id}"
                . " | Size: {$packet->getLength()}"
                . " | HEX: "
                . strtoupper(
                    bin2hex($data)
                )
                . PHP_EOL;
        }

        /*
         * Basic connection state enforcement.
         *
         * Only the connect request is currently implemented.
         */

        if (
            $client->getState()
                === ClientSession::STATE_CONNECTED
            && $packet->id
                !== ConnectRequestPacket::getId()
        ) {
            throw new RuntimeException(
                'Unexpected packet before handshake: '
                . $packet->id
            );
        }

        $handler = $this->packetRegistry->get(
            $packet->id
        );

        if ($handler === null) {

            echo "[WARNING] Unhandled packet #"
                . $packet->id
                . " from client #"
                . $client->getId()
                . PHP_EOL;

            return;
        }

        $reader = new PacketReader(
            $packet->payload
        );

        $handler->handle(
            $reader,
            $client,
            $this
        );

        if ($reader->remaining() > 0) {

            echo "[WARNING] Packet #"
                . $packet->id
                . " has "
                . $reader->remaining()
                . " unread bytes."
                . PHP_EOL;
        }
    }
public function completeAuthentication(
    ClientSession $client
): void {

    echo "[AUTH] Completing authentication for client #"
        . $client->getId()
        . PHP_EOL;

    // Allocate a Terraria player slot.
    $slot = $this->allocatePlayerSlot($client);

    if ($slot === null) {
        throw new RuntimeException(
            'Server is full. No available player slots.'
        );
    }

    // Mark client as authenticated.
    $client->setState(
        ClientSession::STATE_AUTHENTICATED
    );

    echo "[SERVER] Client #{$client->getId()} authenticated."
        . PHP_EOL;

    // Packet #3: Set User Slot.
    $payload = pack('CC', $slot, 0);

    $client->queuePacket(
        new Packet(3, $payload)
    );

    echo "[SLOT] Sent Set User Slot (#3) for player {$slot}."
        . PHP_EOL;
}
public function releasePlayerSlot(
    ClientSession $client
): void {

    $slot = $client->getPlayerSlot();

    if ($slot === null) {
        return;
    }

    if (($this->playerSlots[$slot] ?? null) === $client) {

        unset($this->playerSlots[$slot]);

        // Clear the previous terrain request.
        unset($this->essentialTileRequests[$slot]);

        unset($this->lastMovementPackets[$slot]);

if ($client->getPlayer()?->hasSpawned()) {

    $this->broadcastToPlayers(
        PlayerActivePacket::create($slot, false),
        $client
    );
}
        echo "[WORLD] Cleared essential tile request "
            . "for player slot {$slot}."
            . PHP_EOL;

        echo "[SLOT] Released player slot {$slot}."
            . PHP_EOL;
    }

    $client->setPlayerSlot(null);
}
    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getPacketRegistry(): PacketRegistry
    {
        return $this->packetRegistry;
    }

    public function getProtocolVersion(): int
    {
        return ServerConfig::PROTOCOL_VERSION;
    }

    public function getGameVersion(): string
    {
        return ServerConfig::GAME_VERSION;
    }

    public function getWorld(): World
{
    return $this->world;
}

public function setEssentialTileRequest(
    ClientSession $client,
    array $request
): void {

    $slot = $client->getPlayerSlot();

    if (
        $slot === null
        || ($this->playerSlots[$slot] ?? null) !== $client
    ) {
        throw new RuntimeException(
            'Invalid player slot for tile request.'
        );
    }

    $this->essentialTileRequests[$slot] = $request;
}

public function getEssentialTileRequest(
    ClientSession $client
): ?array {

    $slot = $client->getPlayerSlot();

    if ($slot === null) {
        return null;
    }

    return $this->essentialTileRequests[$slot] ?? null;
}
public function sendEssentialTiles(
    ClientSession $client,
    array $sections
): void {

    $world = $this->getWorld();

    $packets = [];

    foreach ($sections as $section) {

        // Resolve absolute tile coordinates.
        if (isset($section['tileX'], $section['tileY'])) {

            $tileX = $section['tileX'];
            $tileY = $section['tileY'];

        } elseif (isset($section['startX'], $section['startY'])) {

            $tileX = $section['startX'];
            $tileY = $section['startY'];

        } elseif (isset($section['sectionX'], $section['sectionY'])) {

            $tileX = $section['sectionX'] * 200;
            $tileY = $section['sectionY'] * 150;

        } elseif (isset($section['x'], $section['y'])) {

            $x = $section['x'];
            $y = $section['y'];

            $sectionsX = (int) ceil(
                $world->metadata->width / 200
            );

            $sectionsY = (int) ceil(
                $world->metadata->height / 150
            );

            if (
                $x >= 0 && $x < $sectionsX
                && $y >= 0 && $y < $sectionsY
            ) {
                $tileX = $x * 200;
                $tileY = $y * 150;
            } else {
                $tileX = $x;
                $tileY = $y;
            }

        } else {
            throw new RuntimeException(
                'Unknown section format: '
                . implode(', ', array_keys($section))
            );
        }

        $width = $section['width'];
        $height = $section['height'];

        echo "[WORLD] Encoding section at "
            . "{$tileX}, {$tileY}"
            . PHP_EOL;

        $data = WorldSectionEncoder::encode(
            $world,
            $tileX,
            $tileY,
            $width,
            $height
        );

        $packets[] = TileSectionPacket::create($data);
    }

    // Packet #9 - Status.
    $client->queuePacket(
        StatusPacket::create(
            count($packets),
            'Receiving tile data'
        )
    );

    // Packet #10 - Send Section.
    foreach ($packets as $packet) {
        $client->queuePacket($packet);
    }

    echo "[WORLD] Queued "
        . count($packets)
        . " essential tile sections."
        . PHP_EOL;

    // Packet #49 - Complete Connection.
    $client->queuePacket(
        CompleteConnectionPacket::create()
    );

    echo "[WORLD] Queued Complete Connection (#49)."
        . PHP_EOL;

        $client->queuePacket(
    PingPacket::create()
);


echo "[PING] Sent initial ping request.\n";
}

public function getWorldClock(): WorldClock
{
    return $this->worldClock;
}
public function broadcastToPlayers(
    Packet $packet,
    ?ClientSession $excluded = null
): void {

    foreach ($this->playerSlots as $client) {

        if ($client === $excluded || $client->isClosing()) {
            continue;
        }

        $player = $client->getPlayer();

        if ($player === null || !$player->hasSpawned()) {
            continue;
        }

        $client->queuePacket($packet);
    }
}
public function updatePlayerMovement(
    ClientSession $client,
    Packet $packet
): void {

    $slot = $client->getPlayerSlot();

    if ($slot === null) {
        return;
    }

    $this->lastMovementPackets[$slot] = $packet;

    $this->broadcastToPlayers(
        $packet,
        $client
    );
}

private function sendPlayerSnapshot(
    ClientSession $source,
    ClientSession $target
): void {

    $player = $source->getPlayer();

    if ($player === null || !$player->hasSpawned()) {
        return;
    }

    $slot = $player->getId();

    $target->queuePacket(
        PlayerActivePacket::create($slot, true)
    );

    $target->queuePacket(
        PlayerInfoPacket::create($player)
    );

    $target->queuePacket(
        SpawnPlayerPacket::create($player)
    );

    $target->queuePacket(
        $this->lastMovementPackets[$slot]
            ?? PlayerMovementPacket::createInitial($player)
    );
}
public function synchronizePlayerJoin(
    ClientSession $joiningClient
): void {

    foreach ($this->playerSlots as $otherClient) {

        if (
            $otherClient === $joiningClient
            || $otherClient->isClosing()
        ) {
            continue;
        }

        $otherPlayer = $otherClient->getPlayer();

        if (
            $otherPlayer === null
            || !$otherPlayer->hasSpawned()
        ) {
            continue;
        }

        // Existing player -> New player.
        $this->sendPlayerSnapshot(
            $otherClient,
            $joiningClient
        );

        // New player -> Existing player.
        $this->sendPlayerSnapshot(
            $joiningClient,
            $otherClient
        );
    }

    echo "[SYNC] Multiplayer player synchronization complete.\n";
}
}