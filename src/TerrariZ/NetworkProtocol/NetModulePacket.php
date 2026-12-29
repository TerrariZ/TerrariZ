<?php

declare(strict_types=1);

namespace TerrariZ\NetworkProtocol;

use RuntimeException;
use WeakMap;

use TerrariZ\Network\PacketInterface;
use TerrariZ\Network\PacketReader;
use TerrariZ\Network\ClientSession;
use TerrariZ\Network\Packet;
use TerrariZ\Network\PacketWriter;
use TerrariZ\Utils\NetworkText;
use TerrariZ\Server\Server;
use TerrariZ\Event\Player\PlayerChatEvent;

final class NetModulePacket implements PacketInterface
{
    public const PACKET_ID = 82;

    public const TEXT_MODULE = 1;
    public const SERVER_AUTHOR = 255;

    private const MAX_CHAT_BYTES = 256;
    private const CHAT_INTERVAL_NS = 300_000_000;

    /** @var WeakMap<ClientSession, int|float> */
    private WeakMap $lastChatAt;

    public function __construct()
    {
        $this->lastChatAt = new WeakMap();
    }

    public static function getId(): int
    {
        return self::PACKET_ID;
    }

    public function handle(
        PacketReader $reader,
        ClientSession $client,
        Server $server
    ): void {
        if ($reader->remaining() < 2) {
            throw new RuntimeException(
                'Invalid Net Module payload.'
            );
        }

        $moduleId = $reader->readInt16() & 0xFFFF;

        if ($moduleId !== self::TEXT_MODULE) {
            // Other modules, such as Journey mode research reports,
            // must not be decoded as text or broadcast blindly.
            while ($reader->remaining() > 0) {
                $reader->readByte();
            }

            return;
        }

        $command = $reader->readString();
        $message = $reader->readString();

        if ($reader->remaining() !== 0) {
            throw new RuntimeException(
                'Invalid chat payload.'
            );
        }

        $slot = $client->getPlayerSlot();
        $player = $client->getPlayer();

        if (
            $slot === null
            || $slot < 0
            || $slot >= self::SERVER_AUTHOR
            || $client->isClosing()
            || $player === null
            || !$player->hasSpawned()
        ) {
            return;
        }

        $now = hrtime(true);

        if (
            isset($this->lastChatAt[$client])
            && $now - $this->lastChatAt[$client] < self::CHAT_INTERVAL_NS
        ) {
            return;
        }

        $this->lastChatAt[$client] = $now;

        // Only the ordinary chat command is supported at this stage.
        // In-game chat is never allowed to run server console commands.
        if ($command !== 'Say') {
            $client->queuePacket(
                self::createChat(
                    self::SERVER_AUTHOR,
                    'That chat command is not supported yet.',
                    255,
                    190,
                    80
                )
            );

            return;
        }

        $message = trim($message);

        if (
            $message === ''
            || strlen($message) > self::MAX_CHAT_BYTES
            || preg_match('//u', $message) !== 1
            || preg_match('/[\x00-\x1F\x7F]/', $message) !== 0
        ) {
            return;
        }

        // Prevent player names containing control characters
        // from injecting fake terminal log lines.
        $safeName = preg_replace(
            '/[\x00-\x1F\x7F]/',
            '',
            $player->getName()
        ) ?? 'Player';

        $event = new PlayerChatEvent($player, $client, $message);
$server->getEventManager()->dispatch($event);

if ($event->isCancelled()) {
    return;
}

$message = $event->getMessage();

echo "[CHAT] {$safeName} > {$message}" . PHP_EOL;

$formatted = $event->getFormattedMessage();

$server->broadcastToPlayers(
    $formatted === null
        ? self::createChat($slot, $message)
        : self::createChat(self::SERVER_AUTHOR, $formatted)
);
    }

    public static function createPlayerJoin(string $name): Packet
    {
        // Use a literal, bounded, UTF-8 name; avoid embedded chat tags.
        $name = preg_replace('/[\x00-\x1F\x7F\[\]]/', '', $name) ?? '';
        if ($name === '' || preg_match('//u', $name) !== 1) {
            $name = 'A player';
        }
        $name = substr($name, 0, 200);
        while (preg_match('//u', $name) !== 1) {
            $name = substr($name, 0, -1);
        }

        return self::createChat(
            self::SERVER_AUTHOR,
            '[SERVER] ' . $name . ' has joined the game.',
            255, 85, 255
        );
    }
    public static function createPlayerLeave(string $name): Packet
    {
        // Use a literal, bounded, UTF-8 name; avoid embedded chat tags.
        $name = preg_replace('/[\x00-\x1F\x7F\[\]]/', '', $name) ?? '';
        if ($name === '' || preg_match('//u', $name) !== 1) {
            $name = 'A player';
        }
        $name = substr($name, 0, 200);
        while (preg_match('//u', $name) !== 1) {
            $name = substr($name, 0, -1);
        }

        return self::createChat(
            self::SERVER_AUTHOR,
            '[SERVER] ' . $name . ' has left the game.',
            255, 85, 255
        );
    }

    public static function createChat(
        int $author,
        string $message,
        int $red = 255,
        int $green = 255,
        int $blue = 255
    ): Packet {
        if (
            $author < 0
            || $author > 255
            || $red < 0 || $red > 255
            || $green < 0 || $green > 255
            || $blue < 0 || $blue > 255
            || strlen($message) > self::MAX_CHAT_BYTES
            || preg_match('//u', $message) !== 1
        ) {
            throw new RuntimeException(
                'Invalid outbound chat message.'
            );
        }

        $writer = new PacketWriter();
        $writer->writeUInt16(self::TEXT_MODULE);
        $writer->writeByte($author);
        NetworkText::literal($message)->write($writer);
        $writer->writeByte($red)->writeByte($green)->writeByte($blue);

        return $writer->toPacket(self::PACKET_ID);
    }
}
