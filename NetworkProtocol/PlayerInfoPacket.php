<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Server\Server;

use TerrariZ\Network\Packet;
use TerrariZ\Player\Player;

final class PlayerInfoPacket implements PacketInterface
{
    public static function getId(): int
    {
        return 4;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {

        // Identity and voice
        $playerId = $reader->readByte();
        $skinVariant = $reader->readByte();
        $voiceVariant = $reader->readByte();
        $voicePitchOffset = $reader->readFloat();

        // Appearance
        $hair = $reader->readByte();
        $name = $reader->readString();
        $hairDye = $reader->readByte();

        // Visibility
        $accessoryVisibility = $reader->readUInt16();
        $hideMisc = $reader->readByte();

        // RGB colours
        $hairColor = $this->readColor($reader);
        $skinColor = $this->readColor($reader);
        $eyeColor = $this->readColor($reader);
        $shirtColor = $this->readColor($reader);
        $underShirtColor = $this->readColor($reader);
        $pantsColor = $this->readColor($reader);
        $shoeColor = $this->readColor($reader);

        // Character flags
        $difficultyFlags = $reader->readByte();
        $torchFlags = $reader->readByte();
        $consumableFlags = $reader->readByte();

        // Validate assigned player slot
        if ($client->getPlayerSlot() !== $playerId) {
            echo "[PLAYER] Invalid player ID {$playerId}."
                . PHP_EOL;

            return;
        }

        // Validate hair style
        if ($hair > 162) {
            $hair = 0;
        }

        $player = $client->getPlayer();

        if ($player === null) {
            if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
            echo "[PLAYER] Missing Player object."
                . PHP_EOL;
            }
            return;
        }

        // Save character information
        $player->setCharacterInfo([
            'name' => $name,
            'skinVariant' => $skinVariant,
            'voiceVariant' => $voiceVariant,
            'voicePitchOffset' => $voicePitchOffset,
            'hair' => $hair,
            'hairDye' => $hairDye,

            'accessoryVisibility' => $accessoryVisibility,
            'hideMisc' => $hideMisc,

            'hairColor' => $hairColor,
            'skinColor' => $skinColor,
            'eyeColor' => $eyeColor,
            'shirtColor' => $shirtColor,
            'underShirtColor' => $underShirtColor,
            'pantsColor' => $pantsColor,
            'shoeColor' => $shoeColor,

            'difficultyFlags' => $difficultyFlags,
            'torchFlags' => $torchFlags,
            'consumableFlags' => $consumableFlags,
        ]);

        if ($player->hasSpawned()) {
            $server->broadcastToPlayers(self::create($player), $client);
        }
if (\TerrariZ\Server\ServerConfig::DEBUG_MODE) {
        echo "[PLAYER] Player Info (#4) received."
            . PHP_EOL;

        echo "[PLAYER] {$name} | ID: {$playerId}"
            . PHP_EOL;
}
        if ($reader->remaining() !== 0) {
            echo "[WARNING] Player Info has "
                . $reader->remaining()
                . " trailing bytes."
                . PHP_EOL;
        }
    }

    private function readColor(PacketReader $reader): array
    {
        return array_values(
            unpack('C3', $reader->readBytes(3))
        );
    }

    public static function create(Player $player): Packet
{
    $data = $player->getCharacterInfo();

    $payload = pack(
        'CCCgC',
        $player->getId(),
        $data['skinVariant'],
        $data['voiceVariant'],
        $data['voicePitchOffset'],
        $data['hair']
    );

    $payload .= self::encodePlayerName(
        $data['name']
    );

    $payload .= pack(
        'CvC',
        $data['hairDye'],
        $data['accessoryVisibility'],
        $data['hideMisc']
    );

    $colors = [
        'hairColor',
        'skinColor',
        'eyeColor',
        'shirtColor',
        'underShirtColor',
        'pantsColor',
        'shoeColor',
    ];

    foreach ($colors as $color) {

        $payload .= pack(
            'CCC',
            ...array_values($data[$color])
        );
    }

    $payload .= pack(
        'CCC',
        $data['difficultyFlags'],
        $data['torchFlags'],
        $data['consumableFlags']
    );

    return new Packet(
        self::getId(),
        $payload
    );
}

private static function encodePlayerName(
    string $name
): string {

    $length = strlen($name);
    $payload = '';

    while ($length >= 128) {

        $payload .= chr(
            ($length & 0x7F) | 0x80
        );

        $length >>= 7;
    }

    return $payload . chr($length) . $name;
}
}
