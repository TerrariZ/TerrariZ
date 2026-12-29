<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

final class WorldSectionReader
{
    public static function read(
        WorldFileReader $reader,
        WorldFileHeader $header,
        WorldMetadata $metadata
    ): WorldSections {

        if ($header->version !== 329) {
            throw new RuntimeException(
                "Unsupported world section format: {$header->version}"
            );
        }

        $pointers = $header->sectionPointers;

        if (count($pointers) !== 11) {
            throw new RuntimeException(
                'Invalid world section count.'
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Loading remaining world sections...\n";
}
        $chests = self::readSection(
            $reader,
            $pointers[2],
            $pointers[3],
            'Chests',
            self::readChests(...)
        );

        $signs = self::readSection(
            $reader,
            $pointers[3],
            $pointers[4],
            'Signs',
            self::readSigns(...)
        );

        $npcData = self::readSection(
            $reader,
            $pointers[4],
            $pointers[5],
            'NPCs',
            self::readNPCs(...)
        );

        $tileEntities = self::readSection(
            $reader,
            $pointers[5],
            $pointers[6],
            'Tile Entities',
            self::readTileEntities(...)
        );

        $pressurePlates = self::readSection(
            $reader,
            $pointers[6],
            $pointers[7],
            'Pressure Plates',
            self::readPressurePlates(...)
        );

        $npcHousing = self::readSection(
            $reader,
            $pointers[7],
            $pointers[8],
            'NPC Housing',
            self::readNPCHousing(...)
        );

        $bestiary = self::readSection(
            $reader,
            $pointers[8],
            $pointers[9],
            'Bestiary',
            self::readBestiary(...)
        );

        $creativePowers = self::readSection(
            $reader,
            $pointers[9],
            $pointers[10],
            'Creative Powers',
            self::readCreativePowers(...)
        );

        $footer = self::readSection(
            $reader,
            $pointers[10],
            $reader->getLength(),
            'Footer',
            static fn (WorldFileReader $r): array =>
                self::readFooter($r, $metadata)
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[SUCCESS] All remaining world sections loaded.\n";
}
        return new WorldSections(
            chests: $chests,
            signs: $signs,
            npcs: $npcData['npcs'],
            mobs: $npcData['mobs'],
            shimmeredNPCs: $npcData['shimmeredNPCs'],
            tileEntities: $tileEntities,
            pressurePlates: $pressurePlates,
            npcHousing: $npcHousing,
            bestiary: $bestiary,
            creativePowers: $creativePowers,
            footer: $footer
        );
    }

    // ==============================
    // Section Boundary Protection
    // ==============================

    private static function readSection(
        WorldFileReader $reader,
        int $start,
        int $end,
        string $name,
        callable $decoder
    ): array {

        if (
            $start < 0
            || $end < $start
            || $end > $reader->getLength()
        ) {
            throw new RuntimeException(
                "Invalid boundaries for section: {$name}"
            );
        }

        $length = $end - $start;

        $reader->seek($start);

        $sectionReader = new WorldFileReader(
            $reader->readBytes($length)
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Reading {$name} "
            . "({$length} bytes)...\n";
}
        try {

            $result = $decoder($sectionReader);

            if (
                $sectionReader->getOffset()
                !== $length
            ) {
                throw new RuntimeException(
                    "Expected {$length} bytes, consumed "
                    . $sectionReader->getOffset()
                    . ' bytes.'
                );
            }

        } catch (RuntimeException $exception) {

            $offset = $start
                + $sectionReader->getOffset();

            throw new RuntimeException(
                "Failed reading {$name} at file offset "
                . "{$offset}: "
                . $exception->getMessage(),
                0,
                $exception
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[SUCCESS] {$name} section validated.\n";
}
        return $result;
    }

    private static function validateCount(
        WorldFileReader $reader,
        int $count,
        int $minimumBytes,
        string $name
    ): void {

        $remaining = $reader->getLength()
            - $reader->getOffset();

        if (
            $count < 0
            || $count > intdiv(
                $remaining,
                $minimumBytes
            )
        ) {
            throw new RuntimeException(
                "Invalid {$name} count: {$count}"
            );
        }
    }

    // ==============================
    // Chests
    // ==============================

    private static function readChests(
        WorldFileReader $reader
    ): array {

        $count = $reader->readInt16();

        self::validateCount(
            $reader,
            $count,
            13,
            'chest'
        );

        $chests = [];

        for ($i = 0; $i < $count; $i++) {

            $x = $reader->readInt32();
            $y = $reader->readInt32();

            $name = $reader->readString();

            // Version 329 stores the capacity
            // separately for each chest.
            $slotCount = $reader->readInt32();

            self::validateCount(
                $reader,
                $slotCount,
                2,
                'chest slot'
            );

            $items = [];

            for ($slot = 0; $slot < $slotCount; $slot++) {

                $stack = $reader->readInt16();

                if ($stack < 0) {
                    throw new RuntimeException(
                        "Invalid chest item stack: {$stack}"
                    );
                }

                // Empty slots contain no additional data.
                if ($stack === 0) {
                    continue;
                }

                $items[$slot] = [
                    'stack' => $stack,
                    'netId' => $reader->readInt32(),
                    'prefix' => $reader->readByte(),
                ];
            }

            $chests[] = [
                'id' => $i,
                'x' => $x,
                'y' => $y,
                'name' => $name,
                'slotCount' => $slotCount,
                'items' => $items,
            ];
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[CHESTS] Loaded: {$count}\n";
}
        return $chests;
    }

    // ==============================
    // Signs
    // ==============================

    private static function readSigns(
        WorldFileReader $reader
    ): array {

        $count = $reader->readInt16();

        self::validateCount(
            $reader,
            $count,
            9,
            'sign'
        );

        $signs = [];

        for ($i = 0; $i < $count; $i++) {

            $signs[] = [
                'id' => $i,
                'text' => $reader->readString(),
                'x' => $reader->readInt32(),
                'y' => $reader->readInt32(),
            ];
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[SIGNS] Loaded: {$count}\n";
}
        return $signs;
    }

    // ==============================
    // NPCs and Mobs
    // ==============================

    private static function readNPCs(
        WorldFileReader $reader
    ): array {

        $shimmeredNPCs = [];
        $npcs = [];
        $mobs = [];

        $shimmeredCount = $reader->readInt32();

        self::validateCount(
            $reader,
            $shimmeredCount,
            4,
            'shimmered NPC'
        );

        for ($i = 0; $i < $shimmeredCount; $i++) {
            $shimmeredNPCs[] = $reader->readInt32();
        }

        // Town NPCs use Boolean continuation markers.
        while ($reader->readBoolean()) {

            $npc = [
                'netId' => $reader->readInt32(),
                'displayName' => $reader->readString(),

                'positionX' => $reader->readFloat(),
                'positionY' => $reader->readFloat(),

                'homeless' => $reader->readBoolean(),

                'homeX' => $reader->readInt32(),
                'homeY' => $reader->readInt32(),
            ];

            $variationFlags = $reader->readByte();

            $npc['variationFlags'] = $variationFlags;

            $npc['variationIndex'] =
                ($variationFlags & 0x01) !== 0
                    ? $reader->readInt32()
                    : null;

            $npc['homelessDespawn'] =
                $reader->readBoolean();

            $npcs[] = $npc;
        }

        // Saved mobs.
        while ($reader->readBoolean()) {

            $mobs[] = [
                'netId' => $reader->readInt32(),
                'positionX' => $reader->readFloat(),
                'positionY' => $reader->readFloat(),
            ];
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[NPC] Town NPCs: "
            . count($npcs) . "\n";

        echo "[NPC] Mobs: "
            . count($mobs) . "\n";

        echo "[NPC] Shimmered NPCs: "
            . count($shimmeredNPCs) . "\n";
}
        return [
            'npcs' => $npcs,
            'mobs' => $mobs,
            'shimmeredNPCs' => $shimmeredNPCs,
        ];
    }

    // ==============================
    // Tile Entities
    // ==============================

    private static function readTileEntities(
        WorldFileReader $reader
    ): array {

        $count = $reader->readInt32();

        self::validateCount(
            $reader,
            $count,
            9,
            'tile entity'
        );

        $entities = [];

        $typeNames = [
            0 => 'Training Dummy',
            1 => 'Item Frame',
            2 => 'Logic Sensor',
            3 => 'Display Doll',
            4 => 'Weapon Rack',
            5 => 'Hat Rack',
            6 => 'Food Platter',
            7 => 'Teleportation Pylon',
            8 => 'Display Jar',
            9 => 'Kite Anchor',
            10 => 'Critter Anchor',
        ];

        for ($i = 0; $i < $count; $i++) {

            $type = $reader->readByte();
            $id = $reader->readInt32();

            $x = $reader->readInt16();
            $y = $reader->readInt16();

            $data = match ($type) {

                // Training dummy.
                0 => [
                    'npcId' => $reader->readInt16(),
                ],

                // Item-based entities.
                1, 4, 6, 8 => [
                    'item' => self::readEntityItem($reader),
                ],

                // Logic sensor.
                2 => [
                    'logicCheck' => $reader->readByte(),
                    'on' => $reader->readBoolean(),
                ],

                // Display doll.
                3 => self::readDisplayDoll($reader),

                // Hat rack.
                5 => self::readHatRack($reader),

                // Teleportation pylon.
                7 => [],

                // Kite and critter anchors.
                9, 10 => [
                    'itemType' => $reader->readInt16(),
                ],

                default => throw new RuntimeException(
                    "Unknown tile entity type: {$type}, ID: {$id}"
                ),
            };

            $entities[] = [
                'type' => $type,
                'typeName' => $typeNames[$type],
                'id' => $id,
                'x' => $x,
                'y' => $y,
                'data' => $data,
            ];
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[ENTITIES] Loaded: {$count}\n";
}
        return $entities;
    }

    private static function readEntityItem(
        WorldFileReader $reader
    ): array {
        return [
            'netId' => $reader->readInt16(),
            'prefix' => $reader->readByte(),
            'stack' => $reader->readInt16(),
        ];
    }

    private static function readMaskedItems(
        WorldFileReader $reader,
        int $mask,
        int $slotCount
    ): array {

        $items = [];

        for ($slot = 0; $slot < $slotCount; $slot++) {

            if (($mask & (1 << $slot)) !== 0) {
                $items[$slot] =
                    self::readEntityItem($reader);
            }
        }

        return $items;
    }

    private static function readDisplayDoll(
        WorldFileReader $reader
    ): array {

        $itemMask = $reader->readByte();
        $dyeMask = $reader->readByte();

        $pose = $reader->readByte();

        $extraFlags = $reader->readByte();

        // Ninth equipment slot.
        if (($extraFlags & 0x02) !== 0) {
            $itemMask |= 1 << 8;
        }

        // Ninth dye slot.
        if (($extraFlags & 0x04) !== 0) {
            $dyeMask |= 1 << 8;
        }

        $items = self::readMaskedItems(
            $reader,
            $itemMask,
            9
        );

        $dyes = self::readMaskedItems(
            $reader,
            $dyeMask,
            9
        );

        $misc = self::readMaskedItems(
            $reader,
            $extraFlags & 0x01,
            1
        );

        return [
            'pose' => $pose,
            'extraFlags' => $extraFlags,
            'items' => $items,
            'dyes' => $dyes,
            'misc' => $misc,
        ];
    }

    private static function readHatRack(
        WorldFileReader $reader
    ): array {

        $flags = $reader->readByte();

        $items = self::readMaskedItems(
            $reader,
            $flags & 0x03,
            2
        );

        $dyes = self::readMaskedItems(
            $reader,
            ($flags >> 2) & 0x03,
            2
        );

        return [
            'flags' => $flags,
            'items' => $items,
            'dyes' => $dyes,
        ];
    }

    // ==============================
    // Weighted Pressure Plates
    // ==============================

    private static function readPressurePlates(
        WorldFileReader $reader
    ): array {

        $count = $reader->readInt32();

        self::validateCount(
            $reader,
            $count,
            8,
            'pressure plate'
        );

        $plates = [];

        for ($i = 0; $i < $count; $i++) {

            $plates[] = [
                'x' => $reader->readInt32(),
                'y' => $reader->readInt32(),
            ];
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Pressure Plates: {$count}\n";
}
        return $plates;
    }

    // ==============================
    // NPC Housing
    // ==============================

    private static function readNPCHousing(
        WorldFileReader $reader
    ): array {

        $count = $reader->readInt32();

        self::validateCount(
            $reader,
            $count,
            12,
            'NPC housing'
        );

        $housing = [];

        for ($i = 0; $i < $count; $i++) {

            $housing[] = [
                'npcId' => $reader->readInt32(),
                'homeX' => $reader->readInt32(),
                'homeY' => $reader->readInt32(),
            ];
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] NPC Housing Entries: {$count}\n";
}
        return $housing;
    }

    // ==============================
    // Bestiary
    // ==============================

    private static function readBestiary(
        WorldFileReader $reader
    ): array {

        $kills = [];
        $seen = [];
        $chatted = [];

        $killCount = $reader->readInt32();

        self::validateCount(
            $reader,
            $killCount,
            5,
            'bestiary kill'
        );

        for ($i = 0; $i < $killCount; $i++) {

            $name = $reader->readString();

            $kills[$name] = $reader->readInt32();
        }

        $seenCount = $reader->readInt32();

        self::validateCount(
            $reader,
            $seenCount,
            1,
            'bestiary seen'
        );

        for ($i = 0; $i < $seenCount; $i++) {
            $seen[] = $reader->readString();
        }

        $chatCount = $reader->readInt32();

        self::validateCount(
            $reader,
            $chatCount,
            1,
            'bestiary chat'
        );

        for ($i = 0; $i < $chatCount; $i++) {
            $chatted[] = $reader->readString();
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[BESTIARY] Kill Entries: {$killCount}\n";
        echo "[BESTIARY] Seen Entries: {$seenCount}\n";
        echo "[BESTIARY] Chat Entries: {$chatCount}\n";
}
        return [
            'kills' => $kills,
            'seen' => $seen,
            'chatted' => $chatted,
        ];
    }

    // ==============================
    // Journey Mode Creative Powers
    // ==============================

    private static function readCreativePowers(
        WorldFileReader $reader
    ): array {

        $powers = [];

        $names = [
            0 => 'timeFrozen',
            5 => 'godMode',
            8 => 'timeSpeed',
            9 => 'rainFrozen',
            10 => 'windFrozen',
            11 => 'increasedPlacementRange',
            12 => 'difficulty',
            13 => 'biomeSpreadFrozen',
            14 => 'spawnRate',
        ];

        while ($reader->readBoolean()) {

            $id = $reader->readUInt16();

            $value = match ($id) {

                // Boolean powers.
                0, 5, 9, 10, 11, 13 =>
                    $reader->readBoolean(),

                // Floating-point powers.
                8, 12, 14 =>
                    $reader->readFloat(),

                default => throw new RuntimeException(
                    "Unknown creative power ID: {$id}"
                ),
            };

            $powers[$id] = [
                'id' => $id,
                'name' => $names[$id],
                'value' => $value,
            ];
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[CREATIVE] Powers Loaded: "
            . count($powers) . "\n";
}
        return $powers;
    }

    // ==============================
    // World Footer
    // ==============================

    private static function readFooter(
        WorldFileReader $reader,
        WorldMetadata $metadata
    ): array {

        $valid = $reader->readBoolean();

        $worldName = $reader->readString();
        $worldId = $reader->readInt32();

        if (!$valid) {
            throw new RuntimeException(
                'World footer validity marker is false.'
            );
        }

        if ($worldName !== $metadata->name) {
            throw new RuntimeException(
                "World footer name mismatch: {$worldName}"
            );
        }

        if ($worldId !== $metadata->worldId) {
            throw new RuntimeException(
                "World footer ID mismatch: {$worldId}"
            );
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[FOOTER] World Name: {$worldName}\n";
        echo "[FOOTER] World ID: {$worldId}\n";
}
        return [
            'valid' => true,
            'worldName' => $worldName,
            'worldId' => $worldId,
        ];
    }
}
