## TerrariZ Packet Convention

TerrariZ maintains a consistent packet architecture by separating inbound and outbound packet implementations.

Inbound packets process data received from clients, while outbound packets construct and serialise data sent to clients.

### Packet Implementation Standards

| Feature | Inbound | Outbound |
|---|:---:|:---:|
| `PACKET_ID` constant | ✅ | ✅ |
| `getId()` | ✅ | ✅ |
| Implements `PacketInterface` | ✅ | ❌ |
| `handle()` | ✅ | ❌ |
| `create()` | ❌ | ✅ |
| `PacketReader` | ✅ | ❌ |
| `PacketWriter` | When responding | ✅ |
| Registered in `PacketRegistry` | ✅ | ❌ |

### Inbound Packets

Inbound packets are responsible for receiving, decoding, validating and processing client data.

All inbound packets must:

- Declare a `PACKET_ID` constant.
- Implement `PacketInterface`.
- Provide a static `getId()` method.
- Provide a `handle()` method.
- Use `PacketReader` to decode incoming data.
- Be registered in `PacketRegistry`.
- Validate client-provided data before modifying server state.

Inbound packets may use `PacketWriter` when constructing responses.

### Outbound Packets

Outbound packets are responsible for constructing and serialising data transmitted to clients.

All outbound packets must:

- Declare a `PACKET_ID` constant.
- Provide a static `getId()` method.
- Provide a `create()` method.
- Use `PacketWriter` to encode outgoing data.

Outbound packets must not implement `PacketInterface` or be registered in `PacketRegistry`.

### General Development Standards

- Use `declare(strict_types=1);` in all packet classes.
- Follow Terraria's native binary protocol structure.
- Maintain correct packet IDs and field ordering.
- Avoid unnecessary dependencies.
- Keep packet serialisation and gameplay logic separated where practical.
- Never trust unvalidated client data.

These conventions ensure that TerrariZ remains consistent, maintainable and extensible as additional Terraria packets are implemented.
