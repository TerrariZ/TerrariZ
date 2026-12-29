<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;

use TerrariZ\Network\Packet;
use TerrariZ\World\World;
use TerrariZ\World\WorldClock;

final class WorldInfoPacket
{
    public static function getId(): int
    {
        return 7;
    }

    public static function create(
    World $world,
    ?WorldClock $clock = null
): Packet {
        if ($world->header->version !== 329) {
            throw new RuntimeException(
                'Unsupported world information version.'
            );
        }

        if (PHP_INT_SIZE !== 8) {
            throw new RuntimeException(
                'World Info requires 64-bit PHP.'
            );
        }

        $metadata = $world->metadata;

        $state = $metadata->worldState;
        // Synchronize with the current runtime world time.
if ($clock !== null) {

    $snapshot = $clock->getSnapshot();

    $state['time'] = $snapshot['time'];

    $state['dayTime'] = $snapshot['dayTime'];
}

        $bosses = $state['progression'];
        $special = $metadata->specialWorldFlags;

        $unlocked = $state['unlockedSpawns'];
        $pets = $state['boughtPets'];

        $backgrounds = $state['backgrounds'];

        $payload = '';

        // ==============================
        // World Time
        // ==============================

        $payload .= self::int32(
            (int) $state['time']
        );

        $payload .= self::byte(self::flags(
            $state['dayTime'],
            $state['bloodMoon'],
            $state['eclipse']
        ));

        $payload .= self::byte(
            $state['moonPhase']
        );

        // ==============================
        // World Dimensions
        // ==============================

        $payload .= self::int16($metadata->width);
        $payload .= self::int16($metadata->height);

        $payload .= self::int16($metadata->spawnX);
        $payload .= self::int16($metadata->spawnY);

        $payload .= self::int16(
            (int) $metadata->groundLevel
        );

        $payload .= self::int16(
            (int) $metadata->rockLevel
        );

        // ==============================
        // World Identity
        // ==============================

        $payload .= self::int32(
            $metadata->worldId
        );

        $encodedName = self::string(
            $metadata->name
        );

        $payload .= $encodedName;

        $payload .= self::byte(
            $metadata->gameMode
        );

        // GUID was stored as hexadecimal by
        // WorldMetadataReader. Restore its raw bytes.
        if (
            strlen($metadata->guid) !== 32
            || !ctype_xdigit($metadata->guid)
        ) {
            throw new RuntimeException(
                'Invalid world GUID.'
            );
        }

        $guid = hex2bin($metadata->guid);

        if ($guid === false || strlen($guid) !== 16) {
            throw new RuntimeException(
                'Invalid world GUID bytes.'
            );
        }

        $payload .= $guid;

        $payload .= pack(
            'P',
            $metadata->generatorVersion
        );

        // ==============================
        // Moon and Backgrounds
        // ==============================

        $payload .= self::byte(
            $metadata->moonType
        );

        $payload .= self::byte(
            $backgrounds['tree']
        );

        foreach ($state['treeBackgrounds'] as $style) {
            $payload .= self::byte($style);
        }

        $payload .= self::byte(
            $backgrounds['corruption']
        );

        $payload .= self::byte(
            $backgrounds['jungle']
        );

        $payload .= self::byte(
            $backgrounds['snow']
        );

        $payload .= self::byte(
            $backgrounds['hallow']
        );

        $payload .= self::byte(
            $backgrounds['crimson']
        );

        $payload .= self::byte(
            $backgrounds['desert']
        );

        $payload .= self::byte(
            $backgrounds['ocean']
        );

        $payload .= self::byte(
            $state['mushroomBackground']
        );

        $payload .= self::byte(
            $state['underworldBackground']
        );

        $payload .= self::byte(
            $metadata->iceBackStyle
        );

        $payload .= self::byte(
            $metadata->jungleBackStyle
        );

        $payload .= self::byte(
            $metadata->hellBackStyle
        );

        // ==============================
        // Wind and Clouds
        // ==============================

        $payload .= self::single(
            $state['windSpeed']
        );

        $payload .= self::byte(
            $state['numClouds']
        );

        // ==============================
        // Tree Positions and Styles
        // ==============================

        foreach ($metadata->treeX as $position) {
            $payload .= self::int32($position);
        }

        foreach ($metadata->treeStyles as $style) {
            $payload .= self::byte($style);
        }

        // ==============================
        // Cave Positions and Styles
        // ==============================

        foreach ($metadata->caveBackX as $position) {
            $payload .= self::int32($position);
        }

        foreach ($metadata->caveBackStyles as $style) {
            $payload .= self::byte($style);
        }

        // ==============================
        // Tree Top Variations
        // ==============================

        $variations = $state['treeTopVariations'];

        if (count($variations) < 13) {
            throw new RuntimeException(
                'Insufficient tree top variations.'
            );
        }

        for ($i = 0; $i < 13; $i++) {
            $payload .= self::byte($variations[$i]);
        }

        // ==============================
        // Rain
        // ==============================

        $payload .= self::single(
            $state['isRaining']
                ? $state['tempMaxRain']
                : 0.0
        );

        // ==============================
        // Event Information 1
        // ==============================

        $payload .= self::byte(self::flags(
            $state['shadowOrbSmashed'],
            $bosses['eyeOfCthulhu'],
            $bosses['eaterOfWorlds'],
            $bosses['skeletron'],
            $state['hardMode'],
            $state['downedClown'],
            false, // Server-side characters
            $bosses['plantera']
        ));

        // ==============================
        // Event Information 2
        // ==============================

        $payload .= self::byte(self::flags(
            $bosses['destroyer'],
            $bosses['twins'],
            $bosses['skeletronPrime'],
            $bosses['anyMechBoss'],
            $state['cloudBackgroundActive'] > 0,
            $state['isCrimson'],
            false, // Pumpkin Moon active
            false  // Snow Moon active
        ));

        // ==============================
        // Event Information 3
        // ==============================

        $payload .= self::byte(self::flags(
            false, // Reserved
            $state['fastForwardTime'],
            $state['slimeRainTime'] > 0,
            $bosses['kingSlime'],
            $bosses['queenBee'],
            $bosses['dukeFishron'],
            $bosses['martians'],
            $bosses['lunaticCultist']
        ));

        // ==============================
        // Event Information 4
        // ==============================

        $payload .= self::byte(self::flags(
            $bosses['moonLord'],
            $bosses['halloweenKing'],
            $bosses['halloweenTree'],
            $bosses['christmasQueen'],
            $bosses['santa'],
            $bosses['christmasTree'],
            $bosses['golem'],
            $state['party']['manual']
                || $state['party']['genuine']
        ));

        // ==============================
        // Event Information 5
        // ==============================

        $payload .= self::byte(self::flags(
            $state['downedPirates'],
            $state['downedFrost'],
            $state['downedGoblins'],
            $state['sandstorm']['happening'],
            false, // Old One's Army currently active
            $state['downedDD2']['tier1'],
            $state['downedDD2']['tier2'],
            $state['downedDD2']['tier3']
        ));

        // ==============================
        // Event Information 6
        // ==============================

        $payload .= self::byte(self::flags(
            $state['combatBookUsed'],
            $state['lanternNight']['manual'],
            $bosses['celestialSolar'],
            $bosses['celestialVortex'],
            $bosses['celestialNebula'],
            $bosses['celestialStardust'],
            $state['forceHalloweenToday'],
            $state['forceChristmasToday']
        ));

        // ==============================
        // Event Information 7
        // ==============================

        $payload .= self::byte(self::flags(
            $pets['cat'],
            $pets['dog'],
            $pets['bunny'],
            false, // Free cake
            $special['drunk'],
            $bosses['empressOfLight'],
            $bosses['queenSlime'],
            $special['forTheWorthy']
        ));

        // ==============================
        // Event Information 8
        // ==============================

        $payload .= self::byte(self::flags(
            $special['tenthAnniversary'],
            $special['dontStarve'],
            $bosses['deerclops'],
            $special['notTheBees'],
            $special['remix'],
            $unlocked['blueSlime'],
            $state['combatBookVolumeTwoUsed'],
            $state['peddlersSatchelUsed']
        ));

        // ==============================
        // Event Information 9
        // ==============================

        $payload .= self::byte(self::flags(
            $unlocked['greenSlime'],
            $unlocked['oldSlime'],
            $unlocked['purpleSlime'],
            $unlocked['rainbowSlime'],
            $unlocked['redSlime'],
            $unlocked['yellowSlime'],
            $unlocked['copperSlime'],
            $state['fastForwardTimeToDusk']
        ));

        // ==============================
        // Event Information 10
        // ==============================

        $payload .= self::byte(self::flags(
            $special['noTraps'],
            $special['zenith'],
            $unlocked['truffle'],
            $state['vampireSeed'],
            $state['infectedSeed'],
            $state['teamBasedSpawnsSeed'],
            $special['skyblock'],
            $state['dualDungeonsSeed']
        ));

        // ==============================
        // Event Information 11
        // ==============================

        $payload .= self::byte(self::flags(
            false, // Low Tiles
            $state['forceHalloweenForever'],
            $state['forceChristmasForever'],
            $state['moreLightningSeed'],
            $state['noLightningSeed'],
            $state['noSpidersSeed']
        ));

        // ==============================
        // Sundial and Moondial
        // ==============================

        $payload .= self::byte(
            $state['sundialCooldown']
        );

        $payload .= self::byte(
            $state['moondialCooldown']
        );

        // ==============================
        // Ore Tiers
        // ==============================

        $oreTiers = $state['savedOreTiers'];
        $additionalOres = $state['savedOreTiersAdditional'];

        $payload .= self::int16(
            $additionalOres['copper']
        );

        $payload .= self::int16(
            $additionalOres['iron']
        );

        $payload .= self::int16(
            $additionalOres['silver']
        );

        $payload .= self::int16(
            $additionalOres['gold']
        );

        $payload .= self::int16(
            $oreTiers['cobalt']
        );

        $payload .= self::int16(
            $oreTiers['mythril']
        );

        $payload .= self::int16(
            $oreTiers['adamantite']
        );

        // ==============================
        // Invasion
        // ==============================

        $invasionType = $state['invasionType'];

        if (
            $invasionType < -128
            || $invasionType > 127
        ) {
            throw new RuntimeException(
                'Invalid invasion type.'
            );
        }

        $payload .= pack('c', $invasionType);

        // ==============================
        // Lobby ID
        // ==============================

        // TerrariZ is not using a Steam lobby.
        $payload .= pack('P', 0);

        // ==============================
        // Sandstorm
        // ==============================

        $payload .= self::single(
            $state['sandstorm']['intendedSeverity']
        );

        // ==============================
        // Team-Based Spawn Points
        // ==============================

        $teamSpawns = $state['teamSpawns'];

        $payload .= self::byte(count($teamSpawns));

        foreach ($teamSpawns as $spawn) {
            $payload .= self::int16($spawn['x']);
            $payload .= self::int16($spawn['y']);
        }

        // ==============================
        // Dungeon Location
        // ==============================

        $payload .= self::int16(
            $state['dungeonX']
        );

        $payload .= self::int16(
            $state['dungeonY']
        );

        // ==============================
        // Payload Validation
        // ==============================

        $expectedSize = 163
            + strlen($encodedName)
            + count($teamSpawns) * 4;

        if (strlen($payload) !== $expectedSize) {
            throw new RuntimeException(
                'World Info payload size mismatch. '
                . "Expected: {$expectedSize}, "
                . 'Actual: ' . strlen($payload)
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PACKET] World Info payload: "
            . strlen($payload)
            . " bytes."
            . PHP_EOL;
}
        return new Packet(
            self::getId(),
            $payload
        );
    }

    // ==============================
    // Binary Encoding Helpers
    // ==============================

    private static function byte(int $value): string
    {
        if ($value < 0 || $value > 255) {
            throw new RuntimeException(
                "Byte value out of range: {$value}"
            );
        }

        return pack('C', $value);
    }

    private static function int16(int $value): string
    {
        if ($value < -32768 || $value > 32767) {
            throw new RuntimeException(
                "Int16 value out of range: {$value}"
            );
        }

        return pack('v', $value & 0xFFFF);
    }

    private static function int32(int $value): string
    {
        if (
            $value < -2147483648
            || $value > 2147483647
        ) {
            throw new RuntimeException(
                "Int32 value out of range: {$value}"
            );
        }

        return pack('V', $value & 0xFFFFFFFF);
    }

    private static function single(float $value): string
    {
        return pack('g', $value);
    }

    private static function flags(bool ...$flags): int
    {
        if (count($flags) > 8) {
            throw new RuntimeException(
                'Too many Boolean flags for one byte.'
            );
        }

        $value = 0;

        foreach ($flags as $bit => $enabled) {
            if ($enabled) {
                $value |= 1 << $bit;
            }
        }

        return $value;
    }

    private static function string(string $value): string
    {
        // .NET 7-bit encoded UTF-8 byte length.
        $length = strlen($value);

        $encodedLength = '';

        do {
            $byte = $length & 0x7F;

            $length >>= 7;

            if ($length > 0) {
                $byte |= 0x80;
            }

            $encodedLength .= chr($byte);

        } while ($length > 0);

        return $encodedLength . $value;
    }
}
