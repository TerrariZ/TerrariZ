<?php

declare(strict_types=1);

namespace TerrariZ\Network;

use TerrariZ\Player\Player;

use Socket;
use RuntimeException;

final class ClientSession
{
    public const STATE_CONNECTED = 0;

    public const STATE_AWAITING_PASSWORD = -1;

    public const STATE_HANDSHAKE_ACCEPTED = 1;

    public const STATE_AUTHENTICATED = 2;

    public const STATE_PLAYING = 3;

    private int $state = self::STATE_CONNECTED;

    private PacketBuffer $packetBuffer;

    private string $outgoingBuffer = '';

    private bool $closing = false;

    private int $connectedAt;

    private ?int $playerSlot = null;

    private ?Player $player = null;

    public function __construct(
        private readonly int $id,
        private readonly Socket $socket,
        private readonly string $address
    ) {
        $this->packetBuffer = new PacketBuffer();

        $this->connectedAt = time();
    }

    public function setPlayerSlot(?int $slot): void
    {
        $this->playerSlot = $slot;

        if ($slot === null) {
            $this->player = null;
            return;
        }

        $this->player = new Player($slot);
    }
    public function getPlayer(): ?Player
    {
        return $this->player;
    }  

    public function getPlayerSlot(): ?int
    {
        return $this->playerSlot;
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getSocket(): Socket
    {
        return $this->socket;
    }

    public function getAddress(): string
    {
        return $this->address;
    }

    public function getState(): int
    {
        return $this->state;
    }

    public function setState(int $state): void
    {
        $this->state = $state;
    }

    public function getBuffer(): PacketBuffer
    {
        return $this->packetBuffer;
    }

    public function getConnectedAt(): int
    {
        return $this->connectedAt;
    }

    public function queuePacket(Packet $packet): void
    {
        $encoded = $packet->encode();

        if (
            strlen($this->outgoingBuffer)
            + strlen($encoded) > 1048576
        ) {
            throw new RuntimeException(
                'Outgoing buffer exceeded limit.'
            );
        }

        $this->outgoingBuffer .= $encoded;
    }

    public function hasOutgoingData(): bool
    {
        return $this->outgoingBuffer !== '';
    }

    public function getOutgoingData(): string
    {
        return $this->outgoingBuffer;
    }

    public function consumeOutgoingData(int $length): void
    {
        $this->outgoingBuffer = substr(
            $this->outgoingBuffer,
            $length
        );
    }

    public function closeAfterFlush(): void
    {
        $this->closing = true;
    }

    public function isClosing(): bool
    {
        return $this->closing;
    }
}