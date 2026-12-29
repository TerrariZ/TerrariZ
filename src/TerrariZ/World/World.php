<?php

declare(strict_types=1);

namespace TerrariZ\World;

final class World
{
    public function __construct(
        public readonly WorldFileHeader $header,
        public readonly WorldMetadata $metadata,
        public readonly WorldTileStorage $tiles,
        public readonly WorldSections $sections
    ) {}

    public static function load(string $path): self
    {
        $startTime = microtime(true);
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Loading world: {$path}\n";
}
        $reader = WorldFileReader::fromFile($path);

        $header = WorldFileHeader::read($reader);

        $metadata = WorldMetadataReader::read(
            $reader,
            $header
        );

        $tiles = WorldTileReader::read(
            $reader,
            $header,
            $metadata
        );

        $sections = WorldSectionReader::read(
            $reader,
            $header,
            $metadata
        );

        $elapsed = round(
            microtime(true) - $startTime,
            2
        );
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[WORLD] Name: {$metadata->name}\n";
        echo "[WORLD] Dimensions: "
            . "{$metadata->width}x{$metadata->height}\n";

        echo "[WORLD] Total Tiles: "
            . $tiles->getTileCount() . "\n";

        echo "[WORLD] Total Chests: "
            . $sections->getChestCount() . "\n";

        echo "[WORLD] Total NPCs: "
            . $sections->getNPCCount() . "\n";

        echo "[WORLD] Loading Time: {$elapsed}s\n";

        echo "[SUCCESS] World {$metadata->name} loaded.\n";
}
        return new self(
            $header,
            $metadata,
            $tiles,
            $sections
        );
    }

    public function getName(): string
    {
        return $this->metadata->name;
    }

    public function getWidth(): int
    {
        return $this->metadata->width;
    }

    public function getHeight(): int
    {
        return $this->metadata->height;
    }

    public function getSpawnX(): int
    {
        return $this->metadata->spawnX;
    }

    public function getSpawnY(): int
    {
        return $this->metadata->spawnY;
    }

    public function getTile(int $x, int $y): WorldTile
    {
        return $this->tiles->getTile($x, $y);
    }

    public function getChests(): array
    {
        return $this->sections->chests;
    }

    public function getNPCs(): array
    {
        return $this->sections->npcs;
    }

    public function getSigns(): array
    {
        return $this->sections->signs;
    }

    public function getTileEntities(): array
    {
        return $this->sections->tileEntities;
    }
}
