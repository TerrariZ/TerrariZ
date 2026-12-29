<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

final class WorldFileReader
{
    private int $offset = 0;

    public function __construct(
        private readonly string $data
    ) {}

    public static function fromFile(string $path): self
    {
        if (!is_file($path)) {
            throw new RuntimeException(
                "World file not found: {$path}"
            );
        }

        $data = file_get_contents($path);

        if ($data === false) {
            throw new RuntimeException(
                "Unable to read world file: {$path}"
            );
        }

        return new self($data);
    }

    public function readFloat(): float
{
    return unpack('g', $this->readBytes(4))[1];
}
    public function readDouble(): float
{
    return unpack('e', $this->readBytes(8))[1];
}
    public function readBytes(int $length): string
    {
        $this->requireBytes($length);

        $value = substr(
            $this->data,
            $this->offset,
            $length
        );

        $this->offset += $length;

        return $value;
    }

    public function readByte(): int
    {
        return ord($this->readBytes(1));
    }

    public function readBoolean(): bool
    {
        return $this->readByte() !== 0;
    }

    public function readUInt16(): int
    {
        return unpack('v', $this->readBytes(2))[1];
    }

    public function readInt16(): int
    {
        $value = $this->readUInt16();

        return $value >= 32768
            ? $value - 65536
            : $value;
    }

    public function readUInt32(): int
    {
        return unpack('V', $this->readBytes(4))[1];
    }

    public function readInt32(): int
    {
        $value = $this->readUInt32();

        return $value >= 0x80000000
            ? $value - 0x100000000
            : $value;
    }

    public function readInt64(): int
    {
        return unpack('q', $this->readBytes(8))[1];
    }

    public function readString(): string
    {
        $length = $this->read7BitEncodedInt();

        return $this->readBytes($length);
    }

    public function getOffset(): int
    {
        return $this->offset;
    }

    public function getLength(): int
    {
        return strlen($this->data);
    }

    public function seek(int $offset): void
    {
        if ($offset < 0 || $offset > $this->getLength()) {
            throw new RuntimeException(
                "Invalid world file offset: {$offset}"
            );
        }

        $this->offset = $offset;
    }

    private function read7BitEncodedInt(): int
    {
        $result = 0;

        for ($i = 0; $i < 5; $i++) {
            $byte = $this->readByte();

            if ($i === 4 && ($byte & 0xF8) !== 0) {
                throw new RuntimeException(
                    'Invalid world string length.'
                );
            }

            $result |= ($byte & 0x7F) << ($i * 7);

            if (($byte & 0x80) === 0) {
                return $result;
            }
        }

        throw new RuntimeException(
            'Invalid 7-bit encoded integer.'
        );
    }

    private function requireBytes(int $length): void
    {
        if (
            $length < 0
            || $length > $this->getLength() - $this->offset
        ) {
            throw new RuntimeException(
                'World file underflow. '
                . "Requested: {$length}, "
                . 'Remaining: '
                . ($this->getLength() - $this->offset)
            );
        }
    }
}
