<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

final class WorldFileHeader
{
    public function __construct(
        public readonly int $version,
        public readonly int $fileType,
        public readonly int $revision,
        public readonly bool $isFavorite,
        public readonly array $sectionPointers,
        public readonly array $tileFrameImportant
    ) {}

    public static function read(
        WorldFileReader $reader
    ): self {
        $version = $reader->readUInt32();

        if ($version < 87) {
            throw new RuntimeException(
                "Unsupported world version: {$version}"
            );
        }

        $signature = $reader->readBytes(7);

        if ($signature !== 'relogic') {
            throw new RuntimeException(
                'Invalid Terraria world signature.'
            );
        }

        $fileType = $reader->readByte();

        if ($fileType !== 2) {
            throw new RuntimeException(
                "Invalid world file type: {$fileType}"
            );
        }

        $revision = $reader->readInt32();

        $favoriteFlags = $reader->readBytes(8);

        $isFavorite = (ord($favoriteFlags[0]) & 1) !== 0;

        $sectionCount = $reader->readUInt16();

        $expectedSections = $version >= 220 ? 11 : 10;

        if ($sectionCount !== $expectedSections) {
            throw new RuntimeException(
                "Unexpected section count: {$sectionCount}"
            );
        }

        $sectionPointers = [];

        for ($i = 0; $i < $sectionCount; $i++) {
            $sectionPointers[] = $reader->readInt32();
        }

        $tileCount = $reader->readUInt16();

        $tileFrameBytes = $reader->readBytes(
            (int) ceil($tileCount / 8)
        );

        $tileFrameImportant = [];

        for ($i = 0; $i < $tileCount; $i++) {
            $byteIndex = intdiv($i, 8);
            $bitIndex = $i % 8;

            $tileFrameImportant[$i] =
                (ord($tileFrameBytes[$byteIndex])
                    & (1 << $bitIndex)) !== 0;
        }

        if (
            $reader->getOffset() !== $sectionPointers[0]
        ) {
            throw new RuntimeException(
                'World header offset does not match '
                . 'the first section pointer.'
            );
        }

        $previousPointer = $reader->getOffset();

        foreach ($sectionPointers as $pointer) {
            if (
                $pointer < $previousPointer
                || $pointer > $reader->getLength()
            ) {
                throw new RuntimeException(
                    "Invalid world section pointer: {$pointer}"
                );
            }

            $previousPointer = $pointer;
        }

        return new self(
            $version,
            $fileType,
            $revision,
            $isFavorite,
            $sectionPointers,
            $tileFrameImportant
        );
    }
}
