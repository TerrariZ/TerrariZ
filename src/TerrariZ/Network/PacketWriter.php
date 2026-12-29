<?php

declare(strict_types=1);

namespace TerrariZ\Network;

use RuntimeException;

final class PacketWriter
{
    private string $buffer = '';

    public function writeByte(int $value): self
    {
        if ($value < 0 || $value > 255) {
            throw new RuntimeException(
                "Invalid byte: {$value}"
            );
        }

        $this->buffer .= pack('C', $value);

        return $this;
    }

    public function writeBoolean(
        bool $value
    ): self {
        return $this->writeByte(
            $value ? 1 : 0
        );
    }

    public function writeUInt16(
        int $value
    ): self {
        if ($value < 0 || $value > 65535) {
            throw new RuntimeException(
                "Invalid UInt16: {$value}"
            );
        }

        $this->buffer .= pack('v', $value);

        return $this;
    }

    public function writeInt16(
        int $value
    ): self {
        if ($value < -32768 || $value > 32767) {
            throw new RuntimeException(
                "Invalid Int16: {$value}"
            );
        }

        $this->buffer .= pack(
            'v',
            $value & 0xFFFF
        );

        return $this;
    }

    public function writeInt32(
        int $value
    ): self {
        if (
            $value < -2147483648
            || $value > 2147483647
        ) {
            throw new RuntimeException(
                "Invalid Int32: {$value}"
            );
        }

        $this->buffer .= pack(
            'V',
            $value & 0xFFFFFFFF
        );

        return $this;
    }

    public function writeFloat(
        float $value
    ): self {
        $this->buffer .= pack('g', $value);

        return $this;
    }

    public function writeBytes(
        string $data
    ): self {
        $this->buffer .= $data;

        return $this;
    }

    public function writeString(
        string $value
    ): self {
        $length = strlen($value);

        $this->write7BitEncodedInt($length);

        $this->buffer .= $value;

        return $this;
    }

    private function write7BitEncodedInt(
        int $value
    ): void {
        if ($value < 0 || $value > 2147483647) {
            throw new RuntimeException(
                'Invalid string length.'
            );
        }

        while ($value >= 0x80) {

            $this->buffer .= chr(
                ($value & 0x7F) | 0x80
            );

            $value >>= 7;
        }

        $this->buffer .= chr($value);
    }

    public function getBuffer(): string
    {
        return $this->buffer;
    }

    public function getLength(): int
    {
        return strlen($this->buffer);
    }

    public function clear(): void
    {
        $this->buffer = '';
    }

    public function toPacket(
        int $packetId
    ): Packet {
        return new Packet(
            $packetId,
            $this->buffer
        );
    }
}