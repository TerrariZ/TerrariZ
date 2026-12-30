<?php

declare(strict_types=1);

namespace TerrariZ\Server;

use RuntimeException;
use TerrariZ\Item\ItemManager;
use TerrariZ\NetworkProtocol\ItemDropPacket;
use TerrariZ\NetworkProtocol\ItemDespawnPacket;
use TerrariZ\NetworkProtocol\PlayerZonePacket;
use TerrariZ\Server\ServerConfig;
use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\PacketRegistry;
use TerrariZ\Network\ClientSession;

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
use TerrariZ\NetworkProtocol\RequestWorldDataPacket;
use TerrariZ\NetworkProtocol\RequestEssentialTilesPacket;
use TerrariZ\NetworkProtocol\RequestSectionPacket;
use TerrariZ\NetworkProtocol\StatusPacket;
use TerrariZ\NetworkProtocol\CompleteConnectionPacket;
use TerrariZ\NetworkProtocol\SpawnPlayerPacket;
use TerrariZ\NetworkProtocol\PingPacket;
use TerrariZ\NetworkProtocol\TileSectionPacket;
use TerrariZ\NetworkProtocol\PlayerActivePacket;
use TerrariZ\NetworkProtocol\PlayerMovementPacket;
use TerrariZ\NetworkProtocol\ModifyTilePacket;
use TerrariZ\NetworkProtocol\TileSquarePacket;

use TerrariZ\NetworkProtocol\PlayerItemAnimationPacket;
use TerrariZ\NetworkProtocol\ItemUseSoundPacket;
use TerrariZ\NetworkProtocol\NetModulePacket;

use TerrariZ\World\World;
use TerrariZ\World\WorldClock;
use TerrariZ\World\WorldSectionEncoder;

use TerrariZ\Plugin\PluginManager;
use TerrariZ\Event\EventManager;

use TerrariZ\Event\Player\PlayerQuitEvent;
use TerrariZ\Event\Server\ServerStartEvent;

use TerrariZ\Permission\PermissionManager;
final class Server
{

    
    private const SECTION_WIDTH = 200;
    private const SECTION_HEIGHT = 150;
    private const TILE_SIZE = 16;

    private PacketRegistry $packetRegistry;
    private readonly World $world;
    private WorldClock $worldClock;
    private ItemManager $itemManager;
    private float $startedAt;
    private readonly PluginManager $pluginManager;
    private readonly PermissionManager $permissionManager;

    private ?\TerrariZ\Command\CommandManager $commandManager = null;


    /** @var array<int, array<string, bool>> Client ID => queued sections */
    private array $queuedSections = [];

    /** @var array<int, string> Client ID => last streamed center */
    private array $lastSectionCenters = [];

    /** @var array<int, array> Player slot => essential tile request */
    private array $essentialTileRequests = [];

    /** @var array<int, ClientSession> */
    private array $playerSlots = [];

    /** @var array<int, Packet> Last movement packet by player slot */
    private array $lastMovementPackets = [];

    public function __construct()
    {
        echo "[SERVER] Initialising TerrariZ..." . PHP_EOL;

        $worldPath = \TERRARIZ_ROOT
            . DIRECTORY_SEPARATOR
            . ServerConfig::WORLD_FILE;

        $this->world = World::load($worldPath);

        $state = $this->world->metadata->worldState;

        $this->worldClock = new WorldClock(
            $state['dayTime'],
            $state['time']
        );

        echo "[WORLD] World clock initialized." . PHP_EOL;

        $this->itemManager = new ItemManager($this);
        $this->startedAt = hrtime(true) / 1_000_000_000;
        $this->packetRegistry = new PacketRegistry();

        $this->registerPackets();
        $this->permissionManager = new PermissionManager(
    \TERRARIZ_ROOT . '/permissions.json'
);

echo "[PERMISSION] Permission manager initialized." . PHP_EOL;
$this->pluginManager = new PluginManager(
    $this,
    \TERRARIZ_ROOT . '/plugins',
    \TERRARIZ_ROOT . '/plugin_data'
);
$event = new ServerStartEvent($this);
$this->getEventManager()->dispatch($event);
        echo "[SERVER] Registered "
            . $this->packetRegistry->count()
            . " packet handlers."
            . PHP_EOL;

        echo "[SERVER] Initialisation complete." . PHP_EOL;
        if (ServerConfig::DEBUG_MODE) {
    echo "[DEBUG] Debug mode is enabled." . PHP_EOL;
}
    }

    /*
    |--------------------------------------------------------------------------
    | Register packets
    |--------------------------------------------------------------------------
    */

    private function registerPackets(): void
    {
        $this->packetRegistry->register(new ConnectRequestPacket());
        $this->packetRegistry->register(new SendPasswordPacket());
        $this->packetRegistry->register(new PlayerInfoPacket());
        $this->packetRegistry->register(new PlayerHealthPacket());
        $this->packetRegistry->register(new PlayerManaPacket());
        $this->packetRegistry->register(new ClientUUIDPacket());
        $this->packetRegistry->register(new PlayerBuffPacket());
        $this->packetRegistry->register(new AddPlayerBuffPacket());
        $this->packetRegistry->register(new PlayerSetLoadoutPacket());
        $this->packetRegistry->register(new PlayerPlatformInfoPacket());
        $this->packetRegistry->register(new PlayerInventorySlotPacket());
        $this->packetRegistry->register(new RequestWorldDataPacket());
        $this->packetRegistry->register(new RequestEssentialTilesPacket());
        $this->packetRegistry->register(new SpawnPlayerPacket());
        $this->packetRegistry->register(new PingPacket());
        $this->packetRegistry->register(new PlayerMovementPacket());
        $this->packetRegistry->register(new RequestSectionPacket());
        $this->packetRegistry->register(new ModifyTilePacket());
        $this->packetRegistry->register(new TileSquarePacket());
        $this->packetRegistry->register(new ItemDropPacket());
        $this->packetRegistry->register(new ItemDespawnPacket());
        $this->packetRegistry->register(new PlayerZonePacket());
        $this->packetRegistry->register(
    new PlayerItemAnimationPacket()
);

$this->packetRegistry->register(
    new ItemUseSoundPacket()
);

$this->packetRegistry->register(
    new NetModulePacket()
);

    }

    /*
    |--------------------------------------------------------------------------
    | Player slots and authentication
    |--------------------------------------------------------------------------
    */

    private function allocatePlayerSlot(
        ClientSession $client
    ): ?int {
        for ($slot = 0; $slot < ServerConfig::MAX_PLAYERS; $slot++) {
            if (!isset($this->playerSlots[$slot])) {
                $this->playerSlots[$slot] = $client;

               if ($client->getPlayer() !== null) {
    $this->permissionManager->detachPlayer(
        $client->getPlayer()
    );
}

$client->setPlayerSlot($slot);

$client->getPlayer()?->initializePermissions(
    $this->permissionManager
);
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
                echo "[SLOT] Assigned player slot {$slot} to client #"
                    . $client->getId()
                    . PHP_EOL;
}
                return $slot;
            }
        }

        return null;
    }

    public function completeAuthentication(
        ClientSession $client
    ): void {
        if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[AUTH] Completing authentication for client #"
            . $client->getId()
            . PHP_EOL;
        }
        $slot = $this->allocatePlayerSlot($client);

        if ($slot === null) {
            throw new RuntimeException(
                'Server is full. No available player slots.'
            );
        }

        $client->setState(
            ClientSession::STATE_AUTHENTICATED
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[SERVER] Client #{$client->getId()} authenticated."
            . PHP_EOL;
}
        // Packet #3 - Set User Slot.
        $payload = pack('CC', $slot, 0);

        $client->queuePacket(
            new Packet(3, $payload)
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[SLOT] Sent Set User Slot (#3) for player {$slot}."
            . PHP_EOL;
}
    }

   public function releasePlayerSlot(ClientSession $client): void
{
    $clientId = $client->getId();
    $slot = $client->getPlayerSlot();
    $player = $client->getPlayer();

    // Clear client-specific world streaming data.
    unset(
        $this->queuedSections[$clientId],
        $this->lastSectionCenters[$clientId]
    );

    if (
        $slot !== null
        && ($this->playerSlots[$slot] ?? null) === $client
    ) {
        if ($player !== null && $player->hasSpawned()) {

            // Dispatch the quit event.
            $event = new PlayerQuitEvent($player, $client);

            $this->getEventManager()->dispatch($event);

            // Notify other clients.
            $this->broadcastToPlayers(
                PlayerActivePacket::create($slot, false),
                $client
            );

            // Broadcast the quit announcement.
            if ($event->getMessage() !== null) {
                $this->broadcastToPlayers(
                    NetModulePacket::createChat(
                        NetModulePacket::SERVER_AUTHOR,
                        $event->getMessage(),
                        255, 85, 255
                    ),
                    $client
                );
            }
        }

        // Release server-side player data.
        unset(
            $this->playerSlots[$slot],
            $this->essentialTileRequests[$slot],
            $this->lastMovementPackets[$slot]
        );

        if (ServerConfig::DEBUG_MODE) {
            echo "[WORLD] Cleared essential tile request "
                . "for player slot {$slot}."
                . PHP_EOL;

            echo "[SLOT] Released player slot {$slot}."
                . PHP_EOL;
        }
    }

    // Detach permissions after the quit event.
    if ($player !== null) {
        $this->permissionManager->detachPlayer($player);
    }

    // Clear the client slot last.
    $client->setPlayerSlot(null);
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
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[RECV] Client #"
                . $client->getId()
                . " | Packet: {$packet->id}"
                . " | Size: {$packet->getLength()}"
                . " | HEX: "
                . strtoupper(bin2hex($data))
                . PHP_EOL;
            }
        }

        if (
            $client->getState() === ClientSession::STATE_CONNECTED
            && $packet->id !== ConnectRequestPacket::getId()
        ) {
            throw new RuntimeException(
                'Unexpected packet before handshake: ' . $packet->id
            );
        }

        $handler = $this->packetRegistry->get($packet->id);

        if ($handler === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Unhandled packet #"
                . $packet->id
                . " from client #"
                . $client->getId()
                . PHP_EOL;
            }
            return;
        }

        $reader = new PacketReader($packet->payload);

        $handler->handle($reader, $client, $this);

        if ($reader->remaining() > 0) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Packet #"
                . $packet->id
                . " has "
                . $reader->remaining()
                . " unread bytes."
                . PHP_EOL;
            }
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Essential tile requests
    |--------------------------------------------------------------------------
    */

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

        if (
            $slot === null
            || ($this->playerSlots[$slot] ?? null) !== $client
        ) {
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
                $tileX = $section['sectionX'] * self::SECTION_WIDTH;
                $tileY = $section['sectionY'] * self::SECTION_HEIGHT;
            } elseif (isset($section['x'], $section['y'])) {
                $x = $section['x'];
                $y = $section['y'];

                $sectionsX = (int) ceil(
                    $world->metadata->width / self::SECTION_WIDTH
                );

                $sectionsY = (int) ceil(
                    $world->metadata->height / self::SECTION_HEIGHT
                );

                if (
                    $x >= 0 && $x < $sectionsX
                    && $y >= 0 && $y < $sectionsY
                ) {
                    $tileX = $x * self::SECTION_WIDTH;
                    $tileY = $y * self::SECTION_HEIGHT;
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
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WORLD] Encoding section at {$tileX}, {$tileY}"
                . PHP_EOL;
}
            $data = WorldSectionEncoder::encode(
                $world,
                $tileX,
                $tileY,
                $width,
                $height
            );

            $packets[] = [
                'sectionX' => intdiv($tileX, self::SECTION_WIDTH),
                'sectionY' => intdiv($tileY, self::SECTION_HEIGHT),
                'packet' => TileSectionPacket::create($data),
            ];
        }

        // Packet #9 - Status.
        $client->queuePacket(
            StatusPacket::create(
                count($packets),
                'Receiving tile data'
            )
        );

        // Packet #10 - Send Section.
        foreach ($packets as $entry) {
            $client->queuePacket($entry['packet']);

            $this->markSectionQueued(
                $client,
                $entry['sectionX'],
                $entry['sectionY']
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Queued "
            . count($packets)
            . " essential tile sections."
            . PHP_EOL;
}
        // Packet #49 - Complete Connection.
        $client->queuePacket(
            CompleteConnectionPacket::create()
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Queued Complete Connection (#49)." . PHP_EOL;
}
        $client->queuePacket(
            PingPacket::create()
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PING] Sent initial ping request." . PHP_EOL;
    }
    }

    /*
    |--------------------------------------------------------------------------
    | Dynamic world section streaming
    |--------------------------------------------------------------------------
    */

    public function markSectionQueued(
        ClientSession $client,
        int $sectionX,
        int $sectionY
    ): void {
        $key = "{$sectionX}:{$sectionY}";

        $this->queuedSections[$client->getId()][$key] = true;
    }

    public function hasQueuedSection(
        ClientSession $client,
        int $sectionX,
        int $sectionY
    ): bool {
        $key = "{$sectionX}:{$sectionY}";

        return isset(
            $this->queuedSections[$client->getId()][$key]
        );
    }

    public function sendWorldSection(
        ClientSession $client,
        int $sectionX,
        int $sectionY
    ): void {
        $slot = $client->getPlayerSlot();

        if (
            $slot === null
            || ($this->playerSlots[$slot] ?? null) !== $client
            || $client->isClosing()
            || !$client->getPlayer()?->hasSpawned()
        ) {
            return;
        }

        $world = $this->getWorld();

        $sectionsX = (int) ceil(
            $world->metadata->width / self::SECTION_WIDTH
        );

        $sectionsY = (int) ceil(
            $world->metadata->height / self::SECTION_HEIGHT
        );

        if (
            $sectionX < 0
            || $sectionY < 0
            || $sectionX >= $sectionsX
            || $sectionY >= $sectionsY
        ) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[WARNING] Invalid section {$sectionX}, {$sectionY}."
                . PHP_EOL;
            }
            return;
        }

        if ($this->hasQueuedSection($client, $sectionX, $sectionY)) {
            return;
        }

        $tileX = $sectionX * self::SECTION_WIDTH;
        $tileY = $sectionY * self::SECTION_HEIGHT;

        $width = min(
            self::SECTION_WIDTH,
            $world->metadata->width - $tileX
        );

        $height = min(
            self::SECTION_HEIGHT,
            $world->metadata->height - $tileY
        );

        $data = WorldSectionEncoder::encode(
            $world,
            $tileX,
            $tileY,
            $width,
            $height
        );

        $client->queuePacket(
            TileSectionPacket::create($data)
        );

        $this->markSectionQueued(
            $client,
            $sectionX,
            $sectionY
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[SECTION] Queued {$sectionX}, {$sectionY} "
            . "for client #{$client->getId()}."
            . PHP_EOL;
}
    }

    private function streamNearbySections(
        ClientSession $client
    ): void {
        $player = $client->getPlayer();

        if (
            $player === null
            || !$player->hasSpawned()
            || $client->isClosing()
        ) {
            return;
        }

        $x = $player->getPositionX();
        $y = $player->getPositionY();

        $metadata = $this->world->metadata;

        // Movement coordinates are pixels; reject invalid positions.
        if (
            !is_finite($x)
            || !is_finite($y)
            || $x < 0
            || $y < 0
            || $x >= $metadata->width * self::TILE_SIZE
            || $y >= $metadata->height * self::TILE_SIZE
        ) {
            return;
        }

        $centerX = (int) floor(
            $x / (self::SECTION_WIDTH * self::TILE_SIZE)
        );

        $centerY = (int) floor(
            $y / (self::SECTION_HEIGHT * self::TILE_SIZE)
        );

        $clientId = $client->getId();
        $centerKey = "{$centerX}:{$centerY}";

        if (($this->lastSectionCenters[$clientId] ?? null) === $centerKey) {
            return;
        }

        $sectionsX = (int) ceil(
            $metadata->width / self::SECTION_WIDTH
        );

        $sectionsY = (int) ceil(
            $metadata->height / self::SECTION_HEIGHT
        );

        // Load a 5 × 3 section window around this player's position.
        $minX = max(0, $centerX - 2);
        $maxX = min($sectionsX - 1, $centerX + 2);
        $minY = max(0, $centerY - 1);
        $maxY = min($sectionsY - 1, $centerY + 1);

        for ($sectionX = $minX; $sectionX <= $maxX; $sectionX++) {
            for ($sectionY = $minY; $sectionY <= $maxY; $sectionY++) {
                $this->sendWorldSection(
                    $client,
                    $sectionX,
                    $sectionY
                );
            }
        }

        $this->lastSectionCenters[$clientId] = $centerKey;
    }

    /*
    |--------------------------------------------------------------------------
    | Multiplayer synchronization
    |--------------------------------------------------------------------------
    */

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

            try {
                $client->queuePacket($packet);
            } catch (RuntimeException $exception) {
                if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
                echo "[NETWORK] Client #{$client->getId()} output backlog.\n";
                }
                $client->closeAfterFlush();
            }
        }
    }

    public function updatePlayerMovement(
        ClientSession $client,
        Packet $packet
    ): void {
        $slot = $client->getPlayerSlot();

        if (
            $slot === null
            || ($this->playerSlots[$slot] ?? null) !== $client
        ) {
            return;
        }

        $previous = $this->lastMovementPackets[$slot] ?? null;
        $selected = ord($packet->payload[5]);
        $usingItem = (ord($packet->payload[1]) & 0x20) !== 0;

        // Make sure the receiving client has the selected item before
        // its control-use-item simulation starts.
        if ($previous === null
            || ord($previous->payload[5]) !== $selected
            || ($usingItem && (ord($previous->payload[1]) & 0x20) === 0)) {
            $this->synchronizeHeldItem($client);
        }

        $this->lastMovementPackets[$slot] = $packet;

        $this->broadcastToPlayers(
            $packet,
            $client
        );

        $this->streamNearbySections($client);
    }

    public function synchronizeHeldItem(ClientSession $source): void
    {
        $player = $source->getPlayer();
        if ($player === null || !$player->hasSpawned() || $source->isClosing()) {
            return;
        }

        $selected = $player->getSelectedItem();
        $entry = $player->getInventorySlot($selected) ?? [
            'stack' => 0, 'prefix' => 0, 'netId' => 0, 'favoritedFlags' => 0,
        ];
        $this->broadcastToPlayers(PlayerInventorySlotPacket::create(
            $player->getId(), $selected, $entry['stack'], $entry['prefix'],
            $entry['netId'], $entry['favoritedFlags']
        ), $source);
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

        $target->queuePacket(PlayerHealthPacket::create(
            $slot, $player->getHealth(), $player->getMaxHealth()
        ));
        $target->queuePacket(PlayerManaPacket::create(
            $slot, $player->getMana(), $player->getMaxMana()
        ));
        $target->queuePacket(PlayerBuffPacket::create($slot, $player->getBuffs()));
        $target->queuePacket(PlayerZonePacket::create($slot, $player->getZoneFlags()));
        $target->queuePacket(PlayerSetLoadoutPacket::create(
            $slot, $player->getLoadoutId(), $player->getAccessoryVisibility()
        ));

        $target->queuePacket(
            SpawnPlayerPacket::create($player)
        );

        // Explicitly clear empty visible slots on slot reuse.
        for ($inventorySlot = 0; $inventorySlot <= 98; $inventorySlot++) {
            $entry = $player->getInventorySlot($inventorySlot) ?? [
                'stack' => 0, 'prefix' => 0, 'netId' => 0, 'favoritedFlags' => 0,
            ];
            $target->queuePacket(PlayerInventorySlotPacket::create(
                $slot,
                $inventorySlot,
                $entry['stack'],
                $entry['prefix'],
                $entry['netId'],
                $entry['favoritedFlags']
            ));
        }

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

            if ($otherPlayer === null || !$otherPlayer->hasSpawned()) {
                continue;
            }

            // Existing player -> New player.
            $this->sendPlayerSnapshot($otherClient, $joiningClient);

            // New player -> Existing player.
            $this->sendPlayerSnapshot($joiningClient, $otherClient);
        }

        $this->itemManager->synchronize($joiningClient);
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[SYNC] Multiplayer player synchronization complete."
            . PHP_EOL;
}
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */
public function getPermissionManager(): PermissionManager
{
    return $this->permissionManager;
}
    public function getPacketRegistry(): PacketRegistry
    {
        return $this->packetRegistry;
    }

    public function getPluginManager(): PluginManager
{
    return $this->pluginManager;
}


public function getCommandManager(): \TerrariZ\Command\CommandManager
{
    return $this->commandManager ??= new \TerrariZ\Command\CommandManager($this);
}


public function getEventManager(): EventManager
{
    return $this->pluginManager->getEventManager();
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

    public function getWorldClock(): WorldClock
    {
        return $this->worldClock;
    }


    public function broadcastTileChange(
    Packet $packet,
    int $tileX,
    int $tileY,
    ?ClientSession $source = null
): void {
    $sectionX = intdiv(
        $tileX,
        self::SECTION_WIDTH
    );

    $sectionY = intdiv(
        $tileY,
        self::SECTION_HEIGHT
    );

    foreach ($this->playerSlots as $client) {
        if (
            $client === $source
            || $client->isClosing()
        ) {
            continue;
        }

        $player = $client->getPlayer();

        if ($player === null || !$player->hasSpawned()) {
            continue;
        }

        if (!$this->hasQueuedSection(
            $client,
            $sectionX,
            $sectionY
        )) {
            continue;
        }

        try {
            $client->queuePacket($packet);
        } catch (RuntimeException $exception) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[NETWORK] Client #{$client->getId()} output backlog." . PHP_EOL;
            }
            $client->closeAfterFlush();
        }
    }
}

    public function getItemManager(): ItemManager
    {
        return $this->itemManager;
    }

    /** @return array<int, ClientSession> */
    public function getOnlinePlayers(): array
    {
        return array_filter(
            $this->playerSlots,
            static fn (ClientSession $client): bool =>
                !$client->isClosing() && ($client->getPlayer()?->hasSpawned() ?? false)
        );
    }

    public function getUptime(): float
    {
        return hrtime(true) / 1_000_000_000 - $this->startedAt;
    }
}
