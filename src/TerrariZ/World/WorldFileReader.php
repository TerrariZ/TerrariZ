<?php

declare(strict_types=1);

namespace TerrariZ\World;

use RuntimeException;

final class WorldFileReader
{
    private int $offset = 0;
    private readonly int $length;

    public function __construct(
        private readonly string $data
    ) {
        $this->length = strlen($data);
    }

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
        $this->requireBytes(4);
        $value = unpack('g', $this->data, $this->offset)[1];
        $this->offset += 4;

        return $value;
    }

    public function readDouble(): float
    {
        $this->requireBytes(8);
        $value = unpack('e', $this->data, $this->offset)[1];
        $this->offset += 8;

        return $value;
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
        if ($this->offset >= $this->length) {
            $this->requireBytes(1);
        }

        return ord($this->data[$this->offset++]);
    }

    public function readBoolean(): bool
    {
        return $this->readByte() !== 0;
    }

    public function readUInt16(): int
    {
        if ($this->length - $this->offset < 2) {
            $this->requireBytes(2);
        }

        $offset = $this->offset;
        $this->offset += 2;

        return ord($this->data[$offset])
            | (ord($this->data[$offset + 1]) << 8);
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
        $this->requireBytes(4);
        $value = unpack('V', $this->data, $this->offset)[1];
        $this->offset += 4;

        return $value;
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
        $this->requireBytes(8);
        // Preserve the existing reader's 64-bit format.
        $value = unpack('q', $this->data, $this->offset)[1];
        $this->offset += 8;

        return $value;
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
        return $this->length;
    }

    public function seek(int $offset): void
    {
        if ($offset < 0 || $offset > $this->length) {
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
        $remaining = $this->length - $this->offset;

        if ($length < 0 || $length > $remaining) {
            throw new RuntimeException(
                'World file underflow. '
                . "Requested: {$length}, "
                . 'Remaining: ' . $remaining
            );
        }
    }
}
