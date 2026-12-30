<?php
declare(strict_types=1);

namespace TerrariZ\Command;

use Closure;
use RuntimeException;
use Throwable;
use TerrariZ\Item\CommandItemCatalog;
use TerrariZ\Item\InventoryGrant;
use TerrariZ\Item\ItemManager;
use TerrariZ\Network\ClientSession;
use TerrariZ\NetworkProtocol\DisconnectPacket;
use TerrariZ\NetworkProtocol\NetModulePacket;
use TerrariZ\NetworkProtocol\PlayerInventorySlotPacket;
use TerrariZ\NetworkProtocol\WorldTimePacket;
use TerrariZ\Permission\PermissionCommands;
use TerrariZ\Server\Server;

final class BuiltinCommands
{
    private ?CommandItemCatalog $catalog = null;
    public function __construct(private readonly Server $server) {}

    public function register(CommandManager $manager): void
    {
        $add = static function (
            string $name, string $description, string $usage, Closure $handler,
            array $aliases = [], bool $consoleOnly = false
        ) use ($manager): void {
            $manager->registerCommand(new CallbackCommand(
                $name, $description, $usage, 'terrariz.command.' . $name,
                $handler, $aliases, $consoleOnly
            ));
        };

        $add('help', 'List available commands', '/help [command]',
            function (CommandSender $sender, array $args) use ($manager): void {
                if (count($args) > 1) {
                    throw new RuntimeException('Usage: /help [command]');
                }
                if (isset($args[0])) {
                    $name = ltrim($args[0], '/');
                    $command = $manager->getCommand($name);
                    if ($command === null || !$manager->canExecute($sender, $name)) {
                        throw new RuntimeException('Unknown or unavailable command.');
                    }
                    $sender->sendMessage($command->getUsage() . ' - ' . $command->getDescription());
                    return;
                }
                $sender->sendMessage('Available commands:');
                foreach ($manager->getCommands() as $name => $command) {
                    if ($manager->canExecute($sender, (string) $name)) {
                        $sender->sendMessage($command->getUsage() . ' - ' . $command->getDescription());
                    }
                }
            }, ['commands']);
        $add('players', 'List online players', '/players',
            function (CommandSender $sender, array $args): void {
                self::expect($args, 0, 0, '/players');
                $players = $this->server->getOnlinePlayers();
                $sender->sendMessage('Online players: ' . count($players));
                foreach ($players as $slot => $client) {
                    $sender->sendMessage("#{$slot} " . self::safeName($client->getPlayer()->getName()));
                }
            }, ['list', 'who', 'listplayers', 'playerlist', 'listplayerscommand', 'playerlistcommand']);
        $add('status', 'Server statistics', '/status',
            function (CommandSender $sender, array $args): void {
                self::expect($args, 0, 0, '/status');
                $sender->sendMessage('Uptime: ' . round($this->server->getUptime(), 1) . 's');
                $sender->sendMessage('Players: ' . count($this->server->getOnlinePlayers()));
                $sender->sendMessage('Memory: ' . round(memory_get_usage(true) / 1048576, 1) . ' MB');
                $sender->sendMessage('Modified tiles: ' . $this->server->getWorld()->tiles->getModifiedTileCount());
                $sender->sendMessage('Active items: ' . $this->server->getItemManager()->getCount());
            });
        $add('plugins', 'List loaded plugins', '/plugins',
            function (CommandSender $sender, array $args): void {
                self::expect($args, 0, 0, '/plugins');
                $plugins = $this->server->getPluginManager()->getPlugins();
                $sender->sendMessage(count($plugins) . ' plugin(s).');
                foreach ($plugins as $plugin) {
                    $sender->sendMessage($plugin->getName() . ' v' . $plugin->getDescription()->version
                        . ($plugin->isEnabled() ? ' (enabled)' : ' (disabled)'));
                }
            }, ['pl']);
        $add('say', 'Broadcast a server message', '/say <message>',
            function (CommandSender $sender, array $args): void {
                $message = implode(' ', $args);
                if ($message === '') {
                    throw new RuntimeException('Usage: /say <message>');
                }
                $message = '[SERVER] ' . strtr($message, ['[' => '［', ']' => '］']);
                if (strlen($message) > 256) {
                    throw new RuntimeException('Broadcast message exceeds the supported chat length.');
                }
                $this->server->broadcastToPlayers(NetModulePacket::createChat(
                    NetModulePacket::SERVER_AUTHOR, $message, 255, 85, 255
                ));
                echo '[SERVER CHAT] ' . $message . PHP_EOL;
            });
        $add('kick', 'Disconnect a player', '/kick <player>',
            function (CommandSender $sender, array $args): void {
                self::expect($args, 1, 1, '/kick <player>');
                $client = $this->findPlayer($sender, $args[0]);
                $name = self::safeName($client->getPlayer()->getName());
                $client->queuePacket(DisconnectPacket::create('Kicked by the server operator.'));
                $client->closeAfterFlush();
                $sender->sendMessage("Kicked {$name}.");
            });
        $add('time', 'Set world time', '/time <dawn|noon|dusk|midnight>',
            function (CommandSender $sender, array $args): void {
                self::expect($args, 1, 1, '/time <dawn|noon|dusk|midnight>');
                [$day, $time] = match (strtolower($args[0])) {
                    'dawn' => [true, 0.0], 'noon' => [true, 27000.0],
                    'dusk' => [false, 0.0], 'midnight' => [false, 16200.0],
                    default => throw new RuntimeException('Usage: /time <dawn|noon|dusk|midnight>'),
                };
                $this->server->getWorldClock()->setTime($day, $time);
                $this->server->broadcastToPlayers(WorldTimePacket::create($day, (int) $time));
                $sender->sendMessage('World time set to ' . strtolower($args[0]) . '.');
            });
        $add('give', 'Grant items to a player', '/give <player|@s> <item|id> [amount] [--direct]',
            fn (CommandSender $sender, array $args) => $this->issueItem($sender, $args, false));
        $add('drop', 'Spawn a world item', '/drop <player|@s> <item|id> [amount]',
            fn (CommandSender $sender, array $args) => $this->issueItem($sender, $args, true));
        $add('stop', 'Stop the server', 'stop [confirm]',
            function (CommandSender $sender, array $args): void {
                self::expect($args, 0, 1, 'stop [confirm]');
                if (!$sender instanceof ConsoleCommandSender) {
                    return;
                }
                if ($this->server->getWorld()->tiles->getModifiedTileCount() > 0
                    && strtolower($args[0] ?? '') !== 'confirm') {
                    $sender->sendMessage('[WARNING] Terrain edits are not saved. Type stop confirm to discard them and stop.');
                    return;
                }
                $sender->sendMessage('[COMMAND] Stopping server.');
                $sender->requestStop();
            }, [], true);

        // Never expose authorization mutations through an in-game command,
        // even if the player has the wildcard permission.
        foreach (['op', 'deop', 'perm'] as $name) {
            $add($name, 'Manage permissions from the local console', $name . ' ...',
                function (CommandSender $sender, array $args) use ($name): void {
                    if (!$sender instanceof ConsoleCommandSender) {
                        return;
                    }
                    if ($name !== 'perm') {
                        self::expect($args, 1, 1, $name . ' <player>');
                    }
                    PermissionCommands::execute(
                        $this->server, $name,
                        $name === 'perm' ? CommandLine::join($args) : $args[0]
                    );
                }, [], true);
        }
    }

    private function getCatalog(): CommandItemCatalog
    {
        if ($this->catalog === null) {
            try {
                $this->catalog = new CommandItemCatalog(
                    \TERRARIZ_ROOT . '/resources/items/item_ids.json',
                    \TERRARIZ_ROOT . '/resources/items/item_stack_limits.json'
                );
            } catch (Throwable $error) {
                echo '[ITEM CATALOG] ' . self::safeName($error->getMessage()) . PHP_EOL;
                throw new RuntimeException('Item catalog unavailable. Check the server console.');
            }
        }
        return $this->catalog;
    }

    private function issueItem(CommandSender $sender, array $args, bool $drop): void
    {
        $command = $drop ? 'drop' : 'give';
        $direct = !$drop && end($args) === '--direct';
        if ($direct) {
            array_pop($args);
        }
        self::expect($args, 2, 3, "/{$command} <player|@s> <item|id> [amount]" . ($drop ? '' : ' [--direct]'));
        $amount = $args[2] ?? '1';
        if (!ctype_digit($amount) || (int) $amount < 1 || (int) $amount > 9999) {
            throw new RuntimeException('Amount must be an integer from 1 to 9999.');
        }
        $amount = (int) $amount;
        $client = $this->findPlayer($sender, $args[0]);
        $player = $client->getPlayer();
        if ($player === null || $client->isClosing()) {
            throw new RuntimeException('Recipient disconnected.');
        }
        $catalog = $this->getCatalog();
        $id = $catalog->resolve($args[1]);
        $name = $catalog->name($id);
        if ($drop) {
            // Existing world-drop manager retains its own compatibility limits.
            if (!ItemManager::validStack($id, $amount)) {
                throw new RuntimeException('The world-drop manager does not support this ID or stack size yet.');
            }
            if ($this->server->getItemManager()->spawn(
                $id, $amount, $player->getPositionX(), $player->getPositionY() + 16.0
            ) === null) {
                throw new RuntimeException('Unable to spawn the item.');
            }
            $sender->sendMessage("Dropped {$name} x{$amount}.");
            return;
        }

        $limit = $catalog->maxStack($id);
        $changes = InventoryGrant::plan($player->getInventory(), $id, $amount, $limit);
        $recipient = self::safeName($player->getName());

        if (!$direct) {
            // Normal vanilla clients own their inventory. Use the existing
            // item pickup protocol, reserving entities for the recipient.
            $this->server->getItemManager()->spawnCommandGrant($client, $id, $amount, $limit);
            $sender->sendMessage("Reserved {$name} x{$amount} for {$recipient} to collect.");
            if (!$sender instanceof PlayerCommandSender || $sender->getClient() !== $client) {
                (new PlayerCommandSender($this->server, $client))->sendMessage("Collect {$name} x{$amount} near you.");
            }
            return;
        }

        // Explicit direct mode for clients that honor server slot updates.
        $packets = [];
        $bytes = 0;
        foreach ($changes as $slot => $item) {
            $packet = PlayerInventorySlotPacket::create(
                $player->getId(), $slot, $item['stack'], $item['prefix'], $item['netId'], $item['favoritedFlags']
            );
            $bytes += strlen($packet->encode());
            $packets[$slot] = $packet;
        }
        // Single-threaded command dispatch: reserve space before queueing any
        // update; do not mutate server inventory if the queue is full.
        if (strlen($client->getOutgoingData()) + $bytes > 1048576) {
            throw new RuntimeException('Recipient network queue is full. Try again.');
        }
        foreach ($packets as $packet) {
            $client->queuePacket($packet);
        }
        foreach ($changes as $slot => $item) {
            $player->setInventorySlot($slot, $item['stack'], $item['prefix'], $item['netId'], $item['favoritedFlags']);
            $this->server->broadcastToPlayers($packets[$slot], $client);
        }

        $sender->sendMessage("Sent inventory updates for {$recipient}: {$name} (ID {$id}) x{$amount}.");
        if (!$sender instanceof PlayerCommandSender || $sender->getClient() !== $client) {
            (new PlayerCommandSender($this->server, $client))->sendMessage("Inventory update sent for {$name} x{$amount}.");
        }
    }

    private function findPlayer(CommandSender $sender, string $name): ClientSession
    {
        if ($name === '@s') {
            if ($sender instanceof PlayerCommandSender && $sender->isActive()) {
                return $sender->getClient();
            }
            throw new RuntimeException('@s is only available to players.');
        }
        $matches = [];
        foreach ($this->server->getOnlinePlayers() as $slot => $client) {
            $player = $client->getPlayer();
            if ($player !== null && ($name === "#{$slot}" || strcasecmp($name, $player->getName()) === 0)) {
                $matches[] = $client;
            }
        }
        if (count($matches) !== 1) {
            throw new RuntimeException('Player not found or ambiguous. Use /players and then #slot.');
        }
        return $matches[0];
    }

    private static function expect(array $args, int $min, int $max, string $usage): void
    {
        if (count($args) < $min || count($args) > $max) {
            throw new RuntimeException("Usage: {$usage}");
        }
    }

    private static function safeName(string $name): string
    {
        $name = preg_replace('/[\x00-\x1F\x7F\[\]]/', '', $name) ?? '';
        return preg_match('//u', $name) === 1 ? $name : 'Player';
    }
}
