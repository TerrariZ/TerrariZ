<?php

declare(strict_types=1);

namespace TerrariZ\Network;

use RuntimeException;

final class PacketReader
{
    private int $offset = 0;

    public function __construct(
        private readonly string $data
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Byte
    |--------------------------------------------------------------------------
    */

    public function readByte(): int
    {
        $this->requireBytes(1);

        return ord(
            $this->data[$this->offset++]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Boolean
    |--------------------------------------------------------------------------
    */

    public function readBoolean(): bool
    {
        return $this->readByte() !== 0;
    }

    /*
    |--------------------------------------------------------------------------
    | UInt16
    |--------------------------------------------------------------------------
    */

    public function readUInt16(): int
    {
        $value = unpack(
            'v',
            $this->readBytes(2)
        );

        return $value[1];
    }

    /*
    |--------------------------------------------------------------------------
    | Int16
    |--------------------------------------------------------------------------
    */

    public function readInt16(): int
    {
        $value = $this->readUInt16();

        return $value >= 32768
            ? $value - 65536
            : $value;
    }

    /*
    |--------------------------------------------------------------------------
    | Int32
    |--------------------------------------------------------------------------
    */

    public function readInt32(): int
    {
        $value = unpack(
            'V',
            $this->readBytes(4)
        )[1];

        return $value >= 0x80000000
            ? $value - 0x100000000
            : $value;
    }

    /*
    |--------------------------------------------------------------------------
    | Float
    |--------------------------------------------------------------------------
    */

    public function readFloat(): float
    {
        return unpack(
            'g',
            $this->readBytes(4)
        )[1];
    }

    /*
    |--------------------------------------------------------------------------
    | Raw bytes
    |--------------------------------------------------------------------------
    */

    public function readBytes(
        int $length
    ): string {
        $this->requireBytes($length);

        $value = substr(
            $this->data,
            $this->offset,
            $length
        );

        $this->offset += $length;

        return $value;
    }

    /*
    |--------------------------------------------------------------------------
    | .NET binary string
    |--------------------------------------------------------------------------
    */

    public function readString(): string
    {
        $length = $this->read7BitEncodedInt();

        return $this->readBytes($length);
    }

    private function read7BitEncodedInt(): int
    {
        $result = 0;

        for ($i = 0; $i < 5; $i++) {

            $byte = $this->readByte();

            // Prevent oversized signed 32-bit lengths.

            if ($i === 4 && ($byte & 0xF8) !== 0) {
                throw new RuntimeException(
                    'Invalid string length.'
                );
            }

            $result |= ($byte & 0x7F)
                << ($i * 7);

            if (($byte & 0x80) === 0) {
                return $result;
            }
        }

        throw new RuntimeException(
            'Invalid 7-bit encoded integer.'
        );
    }

    public function readBool(): bool
    {
        return $this->readByte() !== 0;
    }
    
    /*
    |--------------------------------------------------------------------------
    | Utilities
    |--------------------------------------------------------------------------
    */

    public function remaining(): int
    {
        return strlen($this->data)
            - $this->offset;
    }

    public function getOffset(): int
    {
        return $this->offset;
    }

    private function requireBytes(
        int $length
    ): void {
        if (
            $length < 0
            || $length > $this->remaining()
        ) {
            throw new RuntimeException(
                "Packet underflow. "
                . "Requested: {$length}, "
                . "Remaining: {$this->remaining()}"
            );
        }
    }
}