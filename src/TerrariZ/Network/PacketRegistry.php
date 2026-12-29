<?php

declare(strict_types=1);

namespace TerrariZ\Network;

use RuntimeException;

final class PacketRegistry
{
    private array $handlers = [];

    public function register(
        PacketInterface $handler
    ): void {
        $id = $handler::getId();

        if ($id < 0 || $id > 255) {
            throw new RuntimeException(
                "Invalid packet ID: {$id}"
            );
        }

        if (isset($this->handlers[$id])) {
            throw new RuntimeException(
                "Packet {$id} already registered."
            );
        }

        $this->handlers[$id] = $handler;
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PACKET] Registered #{$id}: "
            . get_class($handler)
            . PHP_EOL;
}
    }

    public function get(
        int $id
    ): ?PacketInterface {
        return $this->handlers[$id] ?? null;
    }

    public function exists(int $id): bool
    {
        return isset($this->handlers[$id]);
    }

    public function count(): int
    {
        return count($this->handlers);
    }

    public function getAll(): array
    {
        return $this->handlers;
    }
}