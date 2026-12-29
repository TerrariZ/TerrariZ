<?php

namespace TerrariZ\Network;

use RuntimeException;

class Packet {

/*
Packet Structure
Offset	Size	Description	Type	Notes
0	2	Packet length in bytes	UInt16/ushort/unsigned short	-
2	1	Packet Type/ID	unsigned byte/byte/UInt8	Use TSAPI's Packetypes.PacketName enum for packet ID's
3	?	Data	?	See the rest of the page for data structures
*/

    public const HEADER_SIZE = 3;

    public const MAX_SIZE = 65535;

    public function __construct(
        public readonly int $id,
        public readonly string $payload
    ) {
        if ($id < 0 || $id > 255) {
            throw new RuntimeException(
                "Invalid packet ID: {$id}"
            );
        }

        if (strlen($payload) + self::HEADER_SIZE > self::MAX_SIZE) {
            throw new RuntimeException(
                'Packet exceeds maximum length'
            );
        }
    }

    public function getLength(): int
    {
        return strlen($this->payload)
            + self::HEADER_SIZE;
    }

    public function encode(): string
    {
        return pack('vC', $this->getLength(), $this->id)
            . $this->payload;
    }

    public static function decode(string $buffer): self
    {
        $bufferLength = strlen($buffer);

        if ($bufferLength < self::HEADER_SIZE) {
            throw new RuntimeException(
                'Packet header is incomplete'
            );
        }

        $length = unpack('v', substr($buffer, 0, 2))[1];

        if ($length < self::HEADER_SIZE) {
            throw new RuntimeException(
                "Invalid packet length: {$length}"
            );
        }

        if ($bufferLength !== $length) {
            throw new RuntimeException(
                "Packet length mismatch. "
                . "Expected {$length}, received {$bufferLength}"
            );
        }

        $packetId = ord($buffer[2]);

        $payload = substr(
            $buffer,
            self::HEADER_SIZE
        );

        return new self($packetId, $payload);
    }
}
