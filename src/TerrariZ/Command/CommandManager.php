<?php

declare(strict_types=1);

namespace TerrariZ\Command;

use RuntimeException;
use TerrariZ\Item\ItemManager;
use TerrariZ\Network\ClientSession;
use TerrariZ\NetworkProtocol\DisconnectPacket;
use TerrariZ\NetworkProtocol\NetModulePacket;
use TerrariZ\NetworkProtocol\PlayerInventorySlotPacket;
use TerrariZ\NetworkProtocol\WorldTimePacket;
use TerrariZ\Server\Server;

final class CommandManager
{
    public function __construct(private readonly Server $server) {}

    /**
     * Local console only. Returns true if shutdown was requested.
     */
    public function execute(string $line): bool
    {
        $line = trim($line);

        if ($line === '' || strlen($line) > 1024
            || preg_match('/[\x00-\x1F\x7F]/', $line) !== 0) {
            return false;
        }

        [$name, $args] = array_pad(explode(' ', $line, 2), 2, '');
        $args = trim($args);

        switch (strtolower($name)) {
            case 'plugins':
    $plugins = $this->server->getPluginManager()->getPlugins();
    echo "[PLUGIN] " . count($plugins) . " plugin(s)." . PHP_EOL;

    foreach ($plugins as $plugin) {
        $status = $plugin->isEnabled() ? 'enabled' : 'disabled';
        echo "  " . $plugin->getName() . " v"
            . $plugin->getDescription()->version
            . " ({$status})" . PHP_EOL;
    }
    break;
    
            case 'help':
                echo "[COMMAND] help | players | status | say <message>\n"
                    . "          kick <player> | time <dawn|noon|dusk|midnight>\n"
                    . "          give <player> <netId> [amount]\n"
                    . "          drop <player> <netId> [amount] | stop [confirm]\n";
                break;

            case 'players':
                $players = $this->server->getOnlinePlayers();
                echo "[COMMAND] Online players: " . count($players) . "\n";
                foreach ($players as $slot => $client) {
                    echo "  #{$slot} " . $client->getPlayer()->getName() . "\n";
                }
                break;

            case 'status':
                echo "[STATUS] Uptime: " . round($this->server->getUptime(), 1) . "s\n";
                echo "[STATUS] Players: " . count($this->server->getOnlinePlayers()) . "\n";
                echo "[STATUS] Memory: " . round(memory_get_usage(true) / 1048576, 1) . " MB\n";
                echo "[STATUS] Modified tiles: " . $this->server->getWorld()->tiles->getModifiedTileCount() . "\n";
                echo "[STATUS] Active items: " . $this->server->getItemManager()->getCount() . "\n";
                break;

            case 'say':
                if ($args === '') {
                    throw new RuntimeException('Usage: say <message>');
                }
$this->server->broadcastToPlayers(
    NetModulePacket::createChat(
        NetModulePacket::SERVER_AUTHOR,
        '[SERVER] ' . $args,
        255, 85, 255
    )
);
                echo "[SERVER CHAT] {$args}\n";
                break;

            case 'kick':
                $client = $this->findPlayer($args);
                $client->queuePacket(DisconnectPacket::create('Kicked by the server operator.'));
                $client->closeAfterFlush();
                echo "[COMMAND] Kicked {$client->getPlayer()->getName()}.\n";
                break;

            case 'time':
                $this->setTime($args);
                break;

            case 'give':
            case 'drop':
                $this->issueItem(strtolower($name), $args);
                break;

            case 'stop':
                if ($this->server->getWorld()->tiles->getModifiedTileCount() > 0
                    && strtolower($args) !== 'confirm') {
                    echo "[WARNING] Terrain edits are not saved. Type stop confirm to discard them and stop.\n";
                    return false;
                }

                echo "[COMMAND] Stopping server.\n";
                return true;

            default:
                echo "[COMMAND] Unknown command. Type help.\n";
        }

        return false;
    }

    private function findPlayer(string $name): ClientSession
    {
        $name = trim($name, " \t\"");

        $matches = [];

        foreach ($this->server->getOnlinePlayers() as $slot => $client) {
            if ($name === "#{$slot}"
                || strcasecmp($client->getPlayer()->getName(), $name) === 0) {
                $matches[] = $client;
            }
        }

        if (count($matches) !== 1) {
            throw new RuntimeException('Player not found or ambiguous. Use players and then #slot.');
        }

        return $matches[0];
    }

    private function setTime(string $args): void
    {
        [$day, $time] = match (strtolower($args)) {
            'dawn' => [true, 0.0],
            'noon' => [true, 27000.0],
            'dusk' => [false, 0.0],
            'midnight' => [false, 16200.0],
            default => throw new RuntimeException('Usage: time <dawn|noon|dusk|midnight>'),
        };

        $this->server->getWorldClock()->setTime($day, $time);
        $this->server->broadcastToPlayers(WorldTimePacket::create($day, (int) $time));
        echo "[COMMAND] World time set to {$args}.\n";
    }

    private function issueItem(string $command, string $args): void
    {
        $parts = array_values(array_filter(
            str_getcsv($args, ' ', '"', ''),
            static fn ($part): bool => $part !== null && $part !== ''
        ));

        if (count($parts) < 2 || count($parts) > 3
            || !ctype_digit($parts[1])
            || (isset($parts[2]) && !ctype_digit($parts[2]))) {
            throw new RuntimeException("Usage: {$command} <player> <netId> [amount]");
        }

        $client = $this->findPlayer($parts[0]);
        $player = $client->getPlayer();
        $type = (int) $parts[1];
        $stack = isset($parts[2]) ? (int) $parts[2] : 1;

        if (!ItemManager::validStack($type, $stack)) {
            throw new RuntimeException('Invalid item ID or stack. Only dirt/stone support stacks in this initial registry.');
        }

        if ($command === 'drop') {
            if ($this->server->getItemManager()->spawn(
                $type, $stack,
                $player->getPositionX(), $player->getPositionY() + 16.0
            ) === null) {
                throw new RuntimeException('Unable to spawn the item.');
            }
            return;
        }

        // Grant directly into a known empty ordinary inventory slot.
        // Do not overwrite an occupied slot or guess other item stack limits.
        for ($slot = 0; $slot < 50; $slot++) {
            $old = $player->getInventorySlot($slot);

            if ($old === null || $old['stack'] <= 0 || $old['netId'] === 0) {
                $packet = PlayerInventorySlotPacket::create(
                    $player->getId(), $slot, $stack, 0, $type, 0
                );
                // Queue the authoritative slot update to the recipient first.
                $client->queuePacket($packet);
                $player->setInventorySlot($slot, $stack, 0, $type, 0);
                $this->server->broadcastToPlayers($packet, $client);
                echo "[COMMAND] Gave {$player->getName()} item {$type} x{$stack}.\n";
                return;
            }
        }

        throw new RuntimeException('No empty inventory slot. Use drop instead.');
    }
}
