<?php

declare(strict_types=1);

namespace TerrariZ\Network;

use RuntimeException;

final class PacketBuffer
{
    private string $buffer = '';

    public function append(string $data): void
    {
        $this->buffer .= $data;
    }

    public function nextPacket(): ?string
    {
        // Need at least the 2-byte length header.

        if (strlen($this->buffer) < 2) {
            return null;
        }

        $length = unpack(
            'v',
            substr($this->buffer, 0, 2)
        )[1];

        if ($length < Packet::HEADER_SIZE) {
            throw new RuntimeException(
                "Invalid packet length: {$length}"
            );
        }

        // Packet has not completely arrived yet.

        if (strlen($this->buffer) < $length) {
            return null;
        }

        // Extract one complete packet.

        $packet = substr(
            $this->buffer,
            0,
            $length
        );

        // Keep everything after this packet.

        $this->buffer = substr(
            $this->buffer,
            $length
        );

        return $packet;
    }

    public function getBufferedLength(): int
    {
        return strlen($this->buffer);
    }

    public function clear(): void
    {
        $this->buffer = '';
    }
}