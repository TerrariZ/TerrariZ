<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

final class WorldMetadataReader
{
    public static function read(
        WorldFileReader $reader,
        WorldFileHeader $header
    ): WorldMetadata {

        $sections = $header->sectionPointers;

        if (!isset($sections[0], $sections[1])) {
            throw new RuntimeException(
                'World metadata section pointers are missing.'
            );
        }

        $reader->seek($sections[0]);

        $sectionEnd = $sections[1];

        // Basic world information
        $name = $reader->readString();
        $seed = $reader->readString();

        $generatorVersion = $reader->readInt64();

        $guid = bin2hex($reader->readBytes(16));

        $worldId = $reader->readInt32();

        $worldBounds = [
            'left' => $reader->readInt32(),
            'right' => $reader->readInt32(),
            'top' => $reader->readInt32(),
            'bottom' => $reader->readInt32(),
        ];

        $height = $reader->readInt32();
        $width = $reader->readInt32();

        // Game mode and secret world flags
        $gameMode = $reader->readInt32();

        $specialWorldFlags = [
            'drunk' => false,
            'forTheWorthy' => false,
            'tenthAnniversary' => false,
            'dontStarve' => false,
            'notTheBees' => false,
            'remix' => false,
            'noTraps' => false,
            'zenith' => false,
            'skyblock' => false,
        ];

        if ($header->version >= 222) {
            $specialWorldFlags['drunk'] = $reader->readBoolean();
        }

        if ($header->version >= 227) {
            $specialWorldFlags['forTheWorthy'] = $reader->readBoolean();
        }

        if ($header->version >= 238) {
            $specialWorldFlags['tenthAnniversary'] = $reader->readBoolean();
        }

        if ($header->version >= 239) {
            $specialWorldFlags['dontStarve'] = $reader->readBoolean();
        }

        if ($header->version >= 241) {
            $specialWorldFlags['notTheBees'] = $reader->readBoolean();
        }

        if ($header->version >= 249) {
            $specialWorldFlags['remix'] = $reader->readBoolean();
        }

        if ($header->version >= 266) {
            $specialWorldFlags['noTraps'] = $reader->readBoolean();
        }

        if ($header->version >= 267) {
            $specialWorldFlags['zenith'] = $reader->readBoolean();
        } else {
            $specialWorldFlags['zenith'] =
                $specialWorldFlags['remix']
                && $specialWorldFlags['drunk'];
        }

        if ($header->version >= 302) {
            $specialWorldFlags['skyblock'] = $reader->readBoolean();
        }

        // Timestamps
        $creationTime = null;
        $lastPlayed = null;

        if ($header->version >= 141) {
            $creationTime = $reader->readInt64();
        }

        if ($header->version >= 284) {
            $lastPlayed = $reader->readInt64();
        }

        // Background and biome information
        $moonType = $reader->readByte();

        $treeX = [
            $reader->readInt32(),
            $reader->readInt32(),
            $reader->readInt32(),
        ];

        $treeStyles = [
            $reader->readInt32(),
            $reader->readInt32(),
            $reader->readInt32(),
            $reader->readInt32(),
        ];

        $caveBackX = [
            $reader->readInt32(),
            $reader->readInt32(),
            $reader->readInt32(),
        ];

        $caveBackStyles = [
            $reader->readInt32(),
            $reader->readInt32(),
            $reader->readInt32(),
            $reader->readInt32(),
        ];

        $iceBackStyle = $reader->readInt32();
        $jungleBackStyle = $reader->readInt32();
        $hellBackStyle = $reader->readInt32();

        // Spawn and terrain boundaries
        $spawnX = $reader->readInt32();
        $spawnY = $reader->readInt32();

        $groundLevel = $reader->readDouble();
        $rockLevel = $reader->readDouble();

        // Remaining world state
        $worldState = [];

        // Time and world location
        $worldState['time'] = $reader->readDouble();
        $worldState['dayTime'] = $reader->readBoolean();
        $worldState['moonPhase'] = $reader->readInt32();
        $worldState['bloodMoon'] = $reader->readBoolean();
        $worldState['eclipse'] = $reader->readBoolean();

        $worldState['dungeonX'] = $reader->readInt32();
        $worldState['dungeonY'] = $reader->readInt32();

        $worldState['isCrimson'] = $reader->readBoolean();

        // Boss progression
        $progression = [
            'eyeOfCthulhu' => $reader->readBoolean(),
            'eaterOfWorlds' => $reader->readBoolean(),
            'skeletron' => $reader->readBoolean(),
            'queenBee' => $reader->readBoolean(),
            'destroyer' => $reader->readBoolean(),
            'twins' => $reader->readBoolean(),
            'skeletronPrime' => $reader->readBoolean(),
            'anyMechBoss' => $reader->readBoolean(),
            'plantera' => $reader->readBoolean(),
            'golem' => $reader->readBoolean(),
        ];

        if ($header->version >= 118) {
            $progression['kingSlime'] = $reader->readBoolean();
        }

        $progression['dukeFishron'] = false;
        $progression['martians'] = false;
        $progression['lunaticCultist'] = false;
        $progression['moonLord'] = false;
        $progression['halloweenKing'] = false;
        $progression['halloweenTree'] = false;
        $progression['christmasQueen'] = false;
        $progression['santa'] = false;
        $progression['christmasTree'] = false;

        $worldState['progression'] = $progression;

        // Town NPC and invasion progression
        $worldState['savedGoblin'] = $reader->readBoolean();
        $worldState['savedWizard'] = $reader->readBoolean();
        $worldState['savedMechanic'] = $reader->readBoolean();

        $worldState['downedGoblins'] = $reader->readBoolean();
        $worldState['downedClown'] = $reader->readBoolean();
        $worldState['downedFrost'] = $reader->readBoolean();
        $worldState['downedPirates'] = $reader->readBoolean();

        // Shadow orbs and hardmode
        $worldState['shadowOrbSmashed'] = $reader->readBoolean();
        $worldState['spawnMeteor'] = $reader->readBoolean();
        $worldState['shadowOrbCount'] = $reader->readByte();
        $worldState['altarCount'] = $reader->readInt32();
        $worldState['hardMode'] = $reader->readBoolean();

        if ($header->version >= 257) {
            $worldState['partyOfDoom'] = $reader->readBoolean();
        } else {
            $worldState['partyOfDoom'] = false;
        }

        // Invasion state
        $worldState['invasionDelay'] = $reader->readInt32();
        $worldState['invasionSize'] = $reader->readInt32();
        $worldState['invasionType'] = $reader->readInt32();
        $worldState['invasionX'] = $reader->readDouble();

        if ($header->version >= 118) {
            $worldState['slimeRainTime'] = $reader->readDouble();
        } else {
            $worldState['slimeRainTime'] = 0.0;
        }

        if ($header->version >= 113) {
            $worldState['sundialCooldown'] = $reader->readByte();
        } else {
            $worldState['sundialCooldown'] = 0;
        }

        // Weather
        $worldState['isRaining'] = $reader->readBoolean();
        $worldState['tempRainTime'] = $reader->readInt32();
        $worldState['tempMaxRain'] = $reader->readFloat();

        // Hardmode ore tiers
        $worldState['savedOreTiers'] = [
            'cobalt' => $reader->readInt32(),
            'mythril' => $reader->readInt32(),
            'adamantite' => $reader->readInt32(),
        ];

        // Surface backgrounds
        $worldState['backgrounds'] = [
            'tree' => $reader->readByte(),
            'corruption' => $reader->readByte(),
            'jungle' => $reader->readByte(),
            'snow' => $reader->readByte(),
            'hallow' => $reader->readByte(),
            'crimson' => $reader->readByte(),
            'desert' => $reader->readByte(),
            'ocean' => $reader->readByte(),
        ];

        $worldState['cloudBackgroundActive'] = $reader->readInt32();
        $worldState['numClouds'] = $reader->readInt16();
        $worldState['windSpeed'] = $reader->readFloat();

        // Angler quest list
        $worldState['anglers'] = [];

        $anglerCount = $reader->readInt32();

        if ($anglerCount < 0 || $anglerCount > 10000) {
            throw new RuntimeException(
                "Invalid Angler count: {$anglerCount}"
            );
        }

        for ($i = 0; $i < $anglerCount; $i++) {
            $worldState['anglers'][] = $reader->readString();
        }

        $worldState['savedAngler'] = $reader->readBoolean();
        $worldState['anglerQuest'] = $reader->readInt32();

        // Additional town NPCs
        $worldState['savedStylist'] = $reader->readBoolean();

        if ($header->version >= 140) {
            $worldState['savedTaxCollector'] = $reader->readBoolean();
        }

        if ($header->version >= 201) {
            $worldState['savedGolfer'] = $reader->readBoolean();
        }

        if ($header->version >= 107) {
            $worldState['invasionSizeStart'] = $reader->readInt32();
        }

        $worldState['cultistDelay'] = $reader->readInt32();

        // Banners and killed enemies
        $killedMobCount = $reader->readInt16();

        if ($killedMobCount < 0 || $killedMobCount > 10000) {
            throw new RuntimeException(
                "Invalid killed mob count: {$killedMobCount}"
            );
        }

        $worldState['killedMobs'] = [];

        for ($i = 0; $i < $killedMobCount; $i++) {
            $worldState['killedMobs'][] = $reader->readInt32();
        }

        $worldState['claimableBanners'] = [];

        if ($header->version >= 289) {
            $bannerCount = $reader->readInt16();

            if ($bannerCount < 0 || $bannerCount > 10000) {
                throw new RuntimeException(
                    "Invalid claimable banner count: {$bannerCount}"
                );
            }

            for ($i = 0; $i < $bannerCount; $i++) {
                $worldState['claimableBanners'][] =
                    $reader->readUInt16();
            }
        }

        // Later boss progression
        if ($header->version >= 140) {
            $worldState['fastForwardTime'] = $reader->readBoolean();
        }

        $worldState['progression']['dukeFishron'] =
            $reader->readBoolean();

        if ($header->version >= 140) {
            $worldState['progression']['martians'] =
                $reader->readBoolean();

            $worldState['progression']['lunaticCultist'] =
                $reader->readBoolean();

            $worldState['progression']['moonLord'] =
                $reader->readBoolean();
        }

        $worldState['progression']['halloweenKing'] =
            $reader->readBoolean();

        $worldState['progression']['halloweenTree'] =
            $reader->readBoolean();

        $worldState['progression']['christmasQueen'] =
            $reader->readBoolean();

        $worldState['progression']['santa'] =
            $reader->readBoolean();

        $worldState['progression']['christmasTree'] =
            $reader->readBoolean();

        if ($header->version >= 140) {
            $worldState['progression']['celestialSolar'] =
                $reader->readBoolean();

            $worldState['progression']['celestialVortex'] =
                $reader->readBoolean();

            $worldState['progression']['celestialNebula'] =
                $reader->readBoolean();

            $worldState['progression']['celestialStardust'] =
                $reader->readBoolean();

            $worldState['celestialActive'] = [
                'solar' => $reader->readBoolean(),
                'vortex' => $reader->readBoolean(),
                'nebula' => $reader->readBoolean(),
                'stardust' => $reader->readBoolean(),
            ];

            $worldState['apocalypse'] = $reader->readBoolean();
        }

        // Party state
        if ($header->version >= 170) {
            $worldState['party'] = [
                'manual' => $reader->readBoolean(),
                'genuine' => $reader->readBoolean(),
                'cooldown' => $reader->readInt32(),
                'npcs' => [],
            ];

            $partyNpcCount = $reader->readInt32();

            if ($partyNpcCount < 0 || $partyNpcCount > 10000) {
                throw new RuntimeException(
                    "Invalid party NPC count: {$partyNpcCount}"
                );
            }

            for ($i = 0; $i < $partyNpcCount; $i++) {
                $worldState['party']['npcs'][] =
                    $reader->readInt32();
            }
        }

        // Sandstorm
        if ($header->version >= 174) {
            $worldState['sandstorm'] = [
                'happening' => $reader->readBoolean(),
                'timeLeft' => $reader->readInt32(),
                'severity' => $reader->readFloat(),
                'intendedSeverity' => $reader->readFloat(),
            ];
        }

        // Old One's Army
        if ($header->version >= 178) {
            $worldState['savedBartender'] = $reader->readBoolean();

            $worldState['downedDD2'] = [
                'tier1' => $reader->readBoolean(),
                'tier2' => $reader->readBoolean(),
                'tier3' => $reader->readBoolean(),
            ];
        }

        // Background variations
        if ($header->version > 194) {
            $worldState['mushroomBackground'] = $reader->readByte();
        }

        if ($header->version >= 215) {
            $worldState['underworldBackground'] = $reader->readByte();
        }

        if ($header->version >= 195) {
            $worldState['treeBackgrounds'] = [
                $reader->readByte(),
                $reader->readByte(),
                $reader->readByte(),
            ];
        } else {
            $worldState['treeBackgrounds'] = [
                $worldState['backgrounds']['tree'],
                $worldState['backgrounds']['tree'],
                $worldState['backgrounds']['tree'],
            ];
        }

        if ($header->version >= 204) {
            $worldState['combatBookUsed'] = $reader->readBoolean();
        }

        // Lantern night
        if ($header->version >= 207) {
            $worldState['lanternNight'] = [
                'cooldown' => $reader->readInt32(),
                'genuine' => $reader->readBoolean(),
                'manual' => $reader->readBoolean(),
                'nextNightIsGenuine' => $reader->readBoolean(),
            ];
        }

        // Tree top variations
        if ($header->version >= 211) {
            $treeVariationCount = $reader->readInt32();

            if ($treeVariationCount < 0 || $treeVariationCount > 1000) {
                throw new RuntimeException(
                    "Invalid tree variation count: {$treeVariationCount}"
                );
            }

            $worldState['treeTopVariations'] = [];

            for ($i = 0; $i < $treeVariationCount; $i++) {
                $worldState['treeTopVariations'][] =
                    $reader->readInt32();
            }
        }

        // Holiday events
        if ($header->version >= 212) {
            $worldState['forceHalloweenToday'] =
                $reader->readBoolean();

            $worldState['forceChristmasToday'] =
                $reader->readBoolean();
        }

        // Additional saved ore tiers
        if ($header->version >= 216) {
            $worldState['savedOreTiersAdditional'] = [
                'copper' => $reader->readInt32(),
                'iron' => $reader->readInt32(),
                'silver' => $reader->readInt32(),
                'gold' => $reader->readInt32(),
            ];
        }

        // Town pets
        if ($header->version >= 217) {
            $worldState['boughtPets'] = [
                'cat' => $reader->readBoolean(),
                'dog' => $reader->readBoolean(),
                'bunny' => $reader->readBoolean(),
            ];
        }

        // Additional bosses
        if ($header->version >= 223) {
            $worldState['progression']['empressOfLight'] =
                $reader->readBoolean();

            $worldState['progression']['queenSlime'] =
                $reader->readBoolean();
        }

        if ($header->version >= 240) {
            $worldState['progression']['deerclops'] =
                $reader->readBoolean();
        }

        // Town NPC and slime unlocks
        $worldState['unlockedSpawns'] = [];

        if ($header->version >= 250) {
            $worldState['unlockedSpawns']['blueSlime'] =
                $reader->readBoolean();
        }

        if ($header->version >= 251) {
            $worldState['unlockedSpawns'] += [
                'merchant' => $reader->readBoolean(),
                'demolitionist' => $reader->readBoolean(),
                'partyGirl' => $reader->readBoolean(),
                'dyeTrader' => $reader->readBoolean(),
                'truffle' => $reader->readBoolean(),
                'armsDealer' => $reader->readBoolean(),
                'nurse' => $reader->readBoolean(),
                'princess' => $reader->readBoolean(),
            ];
        }

        if ($header->version >= 259) {
            $worldState['combatBookVolumeTwoUsed'] =
                $reader->readBoolean();
        }

        if ($header->version >= 260) {
            $worldState['peddlersSatchelUsed'] =
                $reader->readBoolean();
        }

        if ($header->version >= 261) {
            $worldState['unlockedSpawns'] += [
                'greenSlime' => $reader->readBoolean(),
                'oldSlime' => $reader->readBoolean(),
                'purpleSlime' => $reader->readBoolean(),
                'rainbowSlime' => $reader->readBoolean(),
                'redSlime' => $reader->readBoolean(),
                'yellowSlime' => $reader->readBoolean(),
                'copperSlime' => $reader->readBoolean(),
            ];
        }

        // Time control
        if ($header->version >= 264) {
            $worldState['fastForwardTimeToDusk'] =
                $reader->readBoolean();

            $worldState['moondialCooldown'] =
                $reader->readByte();
        }

        // Permanent holiday events
        if ($header->version >= 287) {
            $worldState['forceHalloweenForever'] =
                $reader->readBoolean();

            $worldState['forceChristmasForever'] =
                $reader->readBoolean();
        }

        if ($header->version >= 288) {
            $worldState['vampireSeed'] = $reader->readBoolean();
        }

        if ($header->version >= 296) {
            $worldState['infectedSeed'] = $reader->readBoolean();
        }

        // Temporary events
        if ($header->version >= 291) {
            $worldState['tempMeteorShowerCount'] =
                $reader->readInt32();

            $worldState['tempCoinRain'] =
                $reader->readInt32();
        }

        // Team-based spawns
        if ($header->version >= 297) {
            $worldState['teamBasedSpawnsSeed'] =
                $reader->readBoolean();

            $teamSpawnCount = $reader->readByte();

            $worldState['teamSpawns'] = [];

            for ($i = 0; $i < $teamSpawnCount; $i++) {
                $worldState['teamSpawns'][] = [
                    'x' => $reader->readInt16(),
                    'y' => $reader->readInt16(),
                ];
            }
        }

        if ($header->version >= 304) {
            $worldState['dualDungeonsSeed'] =
                $reader->readBoolean();
        }

        if ($header->version >= 323) {
            $worldState['moreLightningSeed'] =
                $reader->readBoolean();

            $worldState['noLightningSeed'] =
                $reader->readBoolean();
        }

        if ($header->version >= 328) {
            $worldState['noSpidersSeed'] =
                $reader->readBoolean();
        }

        // Deprecated field in versions 299–312
        if ($header->version >= 299 && $header->version < 313) {
            $reader->readUInt32();
        }

        // World manifest
        if ($header->version >= 299) {
            $worldState['worldManifestData'] =
                $reader->readString();
        }

        // Preserve unrecognised trailing header data.
        $remaining = $sectionEnd - $reader->getOffset();

        if ($remaining < 0) {
            throw new RuntimeException(
                'World metadata exceeded its section boundary.'
            );
        }

        $worldState['unknownData'] = $remaining > 0
            ? $reader->readBytes($remaining)
            : '';

        if ($reader->getOffset() !== $sectionEnd) {
            throw new RuntimeException(
                'World metadata did not end at the expected section boundary.'
            );
        }

        return new WorldMetadata(
            $name,
            $seed,
            $generatorVersion,
            $guid,
            $worldId,
            $worldBounds,
            $height,
            $width,
            $gameMode,
            $specialWorldFlags,
            $creationTime,
            $lastPlayed,
            $moonType,
            $treeX,
            $treeStyles,
            $caveBackX,
            $caveBackStyles,
            $iceBackStyle,
            $jungleBackStyle,
            $hellBackStyle,
            $spawnX,
            $spawnY,
            $groundLevel,
            $rockLevel,
            $worldState
        );
    }
}