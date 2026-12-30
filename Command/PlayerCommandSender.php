<?php
declare(strict_types=1);

namespace TerrariZ\Command;

use RuntimeException;
use TerrariZ\Network\ClientSession;
use TerrariZ\NetworkProtocol\NetModulePacket;
use TerrariZ\Player\Player;
use TerrariZ\Server\Server;

final class PlayerCommandSender implements CommandSender
{
    public function __construct(
        private readonly Server $server,
        private readonly ClientSession $client
    ) {}

    public function isActive(): bool
    {
        $slot = $this->client->getPlayerSlot();
        return $slot !== null
            && $this->client->getState() === ClientSession::STATE_PLAYING
            && !$this->client->isClosing()
            && ($this->server->getOnlinePlayers()[$slot] ?? null) === $this->client;
    }
    public function getClient(): ClientSession { return $this->client; }
    public function getPlayer(): Player
    {
        return $this->client->getPlayer() ?? throw new RuntimeException('Player disconnected.');
    }
    public function getName(): string { return $this->getPlayer()->getName(); }
    public function getServer(): Server { return $this->server; }
    public function isConsole(): bool { return false; }
    public function hasPermission(string $permission): bool
    {
        return $this->isActive() && $this->getPlayer()->hasPermission($permission);
    }

    public function sendMessage(string $message): void
    {
        if (!$this->isActive()) {
            return;
        }
        if (preg_match('//u', $message) !== 1) {
            $message = 'Invalid response text.';
        }
        $message = preg_replace('/[\x00-\x09\x0B-\x0C\x0E-\x1F\x7F]/', '', $message) ?? '';
        // Chat packets are limited to 256 bytes. Avoid splitting UTF-8.
        foreach (preg_split('/\r\n|\r|\n/', $message) ?: [] as $line) {
            while ($line !== '') {
                $chunk = substr($line, 0, 256);
                while (preg_match('//u', $chunk) !== 1) {
                    $chunk = substr($chunk, 0, -1);
                }
                try {
                    $this->client->queuePacket(NetModulePacket::createChat(
                        NetModulePacket::SERVER_AUTHOR, $chunk, 255, 220, 120
                    ));
                } catch (RuntimeException $error) {
                    // Never allow a response backlog to crash the server.
                    return;
                }
                $line = substr($line, strlen($chunk));
            }
        }
    }
}
