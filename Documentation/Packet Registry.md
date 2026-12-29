# TerrariZ Packet Registry

## Overview

The TerrariZ Packet Registry is responsible for registering and resolving inbound Terraria network packets.

Each registered packet implements `PacketInterface` and is identified by its unique `PACKET_ID` constant.

When the server receives a packet, the registry resolves the corresponding packet handler, allowing TerrariZ to decode and process incoming client data.

**Protocol:** Terraria329

**Registered inbound packet handlers:** 23

## Registered Packets

### Authentication and Connection

| ID | Packet Class | Description |
|---:|---|---|
| 1 | `ConnectRequestPacket` | Handles initial client connections and protocol validation. |
| 38 | `SendPasswordPacket` | Processes server password authentication. |
| 68 | `ClientUUIDPacket` | Receives the client's unique identifier. |
| 164 | `PlayerPlatformInfoPacket` | Receives client platform information. |
| TBD | `PingPacket` | Handles connection latency requests. |

### Player Management

| ID | Packet Class | Description |
|---:|---|---|
| 4 | `PlayerInfoPacket` | Processes player identity, appearance and character information. |
| 12 | `SpawnPlayerPacket` | Handles player spawning. |
| 13 | `PlayerMovementPacket` | Processes player movement, position and control states. |
| 16 | `PlayerHealthPacket` | Synchronises player health. |
| 42 | `PlayerManaPacket` | Synchronises player mana. |
| 50 | `PlayerBuffPacket` | Synchronises active player buffs. |
| 55 | `AddPlayerBuffPacket` | Processes requests to apply player buffs. |
| 147 | `PlayerSetLoadoutPacket` | Updates the player's active equipment loadout. |
| 36 | `PlayerZonePacket` | Processes player biome and zone information. |
| 41 | `PlayerItemAnimationPacket` | Synchronises player item usage and animations. |

### Inventory and Items

| ID | Packet Class | Description |
|---:|---|---|
| 5 | `PlayerInventorySlotPacket` | Processes individual inventory slot updates. |
| 21 | `ItemDropPacket` | Processes dropped world item data. |
| TBD | `ItemDespawnPacket` | Processes world item removal. |

### World Management

| ID | Packet Class | Description |
|---:|---|---|
| 6 | `RequestWorldDataPacket` | Handles requests for world information. |
| 8 | `RequestEssentialTilesPacket` | Handles requests for essential world tiles during initialisation. |
| TBD | `RequestSectionPacket` | Handles requests for additional world sections. |
| 17 | `ModifyTilePacket` | Processes tile modifications, placement and destruction. |
| 20 | `TileSquarePacket` | Processes updates affecting a region of world tiles. |

## Packet Registration

All inbound packet handlers must be registered during server initialisation.

```php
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
    $this->packetRegistry->register(new PlayerItemAnimationPacket());
}
```

## Packet Convention

| Feature | Inbound | Outbound |
|---|:---:|:---:|
| `PACKET_ID` constant | Yes | Yes |
| `getId()` | Yes | Yes |
| Implements `PacketInterface` | Yes | No |
| `handle()` | Yes | No |
| `create()` | No | Yes |
| `PacketReader` | Yes | No |
| `PacketWriter` | When responding | Yes |
| Registered in `PacketRegistry` | Yes | No |

## Packet Processing Lifecycle

1. The client transmits a network packet.
2. The server receives the packet.
3. The server extracts the packet length and packet ID.
4. The Packet Registry resolves the registered packet handler.
5. The packet handler decodes the payload using `PacketReader`.
6. The packet handler validates the received data.
7. The packet handler processes the packet.
8. The server updates the relevant state.
9. If required, the server constructs a response using `PacketWriter`.
10. The server transmits the response to the relevant clients.

## Adding New Packets

When implementing a new inbound packet:

1. Create the packet class.
2. Declare its `PACKET_ID` constant.
3. Implement `PacketInterface`.
4. Implement `getId()`.
5. Implement `handle()`.
6. Decode the packet payload using `PacketReader`.
7. Validate incoming data.
8. Register the packet in `registerPackets()`.
9. Test the implementation against a compatible vanilla Terraria client.
10. Update this documentation.

Outbound packets must not be registered in the Packet Registry.

## Implementation Status

Registration indicates that a packet handler exists within TerrariZ. It does not necessarily indicate complete vanilla-compatible implementation of the associated gameplay mechanics.

Packet implementations remain subject to protocol verification, testing and further development.

---

*TerrariZ — Reimagining Terraria server software, one packet at a time.*
