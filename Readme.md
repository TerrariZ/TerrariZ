# TerrariZ

**A lightweight, independent Terraria dedicated server implementation written in PHP.**

![Language](https://img.shields.io/badge/Language-PHP-777BB4?logo=php&logoColor=white)
![Protocol](https://img.shields.io/badge/Protocol-Terraria329-blue)
![Status](https://img.shields.io/badge/Status-Active%20Development-orange)
![Dependencies](https://img.shields.io/badge/Dependencies-Zero-brightgreen)

## About TerrariZ

TerrariZ is an experimental Terraria server software implementation built from the ground up in PHP.

The project aims to provide a lightweight, extensible and developer-friendly alternative to the official Terraria dedicated server, allowing developers to build custom multiplayer experiences with greater control over server behaviour.

TerrariZ communicates directly with vanilla Terraria clients through the native Terraria networking protocol, without requiring client-side modifications.

## Project Goals

- Maintain compatibility with vanilla Terraria clients.
- Provide a lightweight and efficient server architecture.
- Implement the Terraria networking protocol natively in PHP.
- Provide a modular and extensible codebase.
- Support custom server-side gameplay mechanics.
- Eliminate reliance on Composer and third-party libraries.
- Establish a foundation for future plugin development.

## Features

### Networking

- Native TCP socket networking.
- Terraria329 protocol support.
- Packet registration and handling.
- Client authentication.
- Password-protected servers.
- Player slot allocation.
- Packet debugging and hexadecimal logging.
- Multiplayer packet broadcasting.

### Player Management

- Player information and appearance.
- Health and mana synchronisation.
- Inventory packet handling.
- Player UUID support.
- Player buffs.
- Equipment loadouts.
- Multiplayer player synchronisation.

### World Management

- Native Terraria `.wld` file reading.
- World header parsing.
- World section parsing.
- Tile data handling.
- World transmission.
- Tile modification handling.

### Server Management

- Configurable server settings.
- Server-side chat broadcasting.
- Native PHP class autoloading.
- Modular packet architecture.
- Debugging and diagnostic logging.

## Development Roadmap

### Core Infrastructure

- [x] Native PHP autoloader
- [x] TCP networking
- [x] Packet reader and writer
- [x] Packet registration system
- [x] Client authentication
- [x] Player slot management
- [x] Player information handling
- [x] Inventory packet handling
- [x] World file loading
- [ ] Comprehensive asynchronous server architecture

### Gameplay

- [x] Complete tile synchronisation (Partial)
- [x] Tile placement and destruction (Partial)
- [ ] Dropped item management
- [ ] Item pickup synchronisation
- [ ] Item physics
- [ ] Combat synchronisation
- [ ] Projectile management
- [ ] NPC management
- [ ] Enemy spawning and AI
- [ ] Liquid simulation
- [ ] World events
- [ ] Boss encounters
- [ ] Native world generation

### World

- [ ] Custom World Generators
- [ ] Vanilla Terraria World Generators

### Extensibility

- [x] Plugin API
- [x] Event-driven architecture
- [ ] Custom commands
- [ ] Permission management
- [ ] Custom gameplay mechanics
- [ ] Comprehensive developer documentation

## Requirements

Before running TerrariZ, ensure your system has:

- PHP 8.1 or newer
- PHP Sockets extension enabled
- A compatible Terraria client
- An existing Terraria world file

TerrariZ does not require Composer or external PHP libraries.

## Installation

Clone the repository:

```bash
git clone https://github.com/TerrariZ/TerrariZ.git
cd TerrariZ
```

Ensure the PHP Sockets extension is enabled in your `php.ini`:

```ini
extension=sockets
```

Start the server:

```bash
php start.php
```

Alternatively, Windows users can execute:

```bat
start.bat
```

## Connecting to the Server

1. Launch Terraria.
2. Select Multiplayer.
3. Select Join via IP.
4. Choose your character.
5. Enter the server's IP address.
6. Enter port `7777`, unless configured otherwise.
7. Enter the server password if required.

For a locally hosted server, use `127.0.0.1`.

## Server Configuration

TerrariZ supports configurable server settings, these configurations can be found in `src/TerrariZ/Server/ServerConfig.php`. Examples of configuration includes:

| Setting | Default |
|---|---|
| Server name | TerrariZ Server |
| Port | 7777 |
| Maximum players | 255 |
| Protocol version | 329 |
| Debug mode | Enabled |
| Packet logging | Enabled |

Disclaimer: Terraria only supports 255 Players in a server. Protocol versions will be bumped regularly so if you are developing specific protocol features, then its recommended not to tap directly into protocol version info.
Configuration options may change throughout development.

## Architecture

TerrariZ is designed around a modular architecture, separating networking, protocol handling, player management and world management.

Its native class autoloader resolves classes within the `TerrariZ` namespace without relying on Composer.

The architecture prioritises:

- Separation of concerns
- Maintainability
- Extensibility
- Strict typing
- Protocol accuracy
- Minimal dependencies

## Why PHP?

PHP is traditionally associated with web development, but its capabilities extend beyond web applications.

TerrariZ demonstrates how PHP can be used to implement:

- Persistent TCP servers
- Binary networking protocols
- Multiplayer game servers
- Real-time state synchronisation
- Event-driven applications
- Complex world data processing

TerrariZ aims to explore what is possible with native PHP in the game server development space.

## Contributing

Contributions, suggestions and bug reports are welcome.

Areas where contributions are particularly valuable include:

- Terraria protocol research
- Packet implementation
- World file parsing
- Gameplay mechanics
- Performance optimisation
- Documentation
- Bug fixes
- Playtesting

When submitting changes, please maintain consistent coding conventions, use strict typing where appropriate and document complex protocol behaviour.

## Development Status

**TerrariZ is currently in early development.**

Although core networking, player handling and world loading functionality have been implemented, many vanilla Terraria gameplay mechanics remain incomplete.

Expect bugs, breaking changes, missing functionality and protocol inconsistencies.

TerrariZ is not currently recommended for production servers or important world saves.

## Disclaimer

TerrariZ is an independent, community-driven project and is not affiliated with, endorsed by or associated with Re-Logic.

Terraria and its associated intellectual property belong to their respective owners.

TerrariZ does not aim to redistribute proprietary Terraria game assets or official server binaries.

---

**TerrariZ — Reimagining Terraria server software, one packet at a time.**
