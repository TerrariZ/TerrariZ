<?php
declare(strict_types=1);

namespace TerrariZ\Command;

use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Throwable;
use TerrariZ\Event\Player\PlayerCommandEvent;
use TerrariZ\Network\ClientSession;
use TerrariZ\Permission\Permission;
use TerrariZ\Plugin\Plugin;
use TerrariZ\Server\Server;

final class CommandManager
{
    /** @var array<string,array{command:CommandInterface,owner:?Plugin,permission:string,consoleOnly:bool}> */
    private array $commands = [];
    /** @var array<string,string> Alias => canonical name */
    private array $names = [];

    public function __construct(private readonly Server $server)
    {
        (new BuiltinCommands($server))->register($this);
    }

    public function registerCommand(CommandInterface $command, ?Plugin $owner = null): void
    {
        if ($owner !== null && (!$owner->isEnabled()
            || $owner->getServer() !== $this->server
            || $this->server->getPluginManager()->getPlugin($owner->getName()) !== $owner)) {
            throw new LogicException('Command owner must be an enabled managed plugin.');
        }
        $name = CommandLine::name($command->getName());
        $permission = Permission::normalize($command->getPermission(), false);
        $names = [$name => true];
        foreach ($command->getAliases() as $alias) {
            if (!is_string($alias)) {
                throw new InvalidArgumentException('Command alias must be a string.');
            }
            $alias = CommandLine::name($alias);
            if (isset($names[$alias])) {
                throw new InvalidArgumentException("Duplicate command alias: {$alias}");
            }
            $names[$alias] = true;
        }
        foreach ($names as $label => $_) {
            if (isset($this->names[$label])) {
                throw new InvalidArgumentException("Command name already registered: {$label}");
            }
        }
        $this->commands[$name] = [
            'command' => $command, 'owner' => $owner, 'permission' => $permission,
            'consoleOnly' => $command->isConsoleOnly(),
        ];
        foreach ($names as $label => $_) {
            $this->names[$label] = $name;
        }
    }

    public function getCommand(string $name): ?CommandInterface
    {
        $entry = $this->lookup($name);
        return $entry['command'] ?? null;
    }

    /** @return array<string,CommandInterface> Only active commands. */
    public function getCommands(): array
    {
        $result = [];
        foreach ($this->commands as $name => $entry) {
            if ($entry['owner'] === null || $entry['owner']->isEnabled()) {
                $result[$name] = $entry['command'];
            }
        }
        return $result;
    }

    public function canExecute(CommandSender $sender, string $name): bool
    {
        $entry = $this->lookup($name);
        return $entry !== null
            && (!$entry['consoleOnly'] || $sender instanceof ConsoleCommandSender)
            && $sender->hasPermission($entry['permission']);
    }

    /** @internal Called by PluginManager even after failed enable. */
    public function unregisterPlugin(Plugin $plugin): void
    {
        foreach ($this->commands as $name => $entry) {
            if ($entry['owner'] === $plugin) {
                unset($this->commands[$name]);
                foreach ($this->names as $label => $canonical) {
                    if ($canonical === (string) $name) {
                        unset($this->names[$label]);
                    }
                }
            }
        }
    }

    /** Existing console contract: return true only when stop is requested. */
    public function execute(string $line): bool
    {
        if (trim($line) === '') {
            return false;
        }
        $sender = new ConsoleCommandSender($this->server);
        $this->dispatch($sender, $line);
        return $sender->isStopRequested();
    }

    /** Route a validated in-game slash command, not a console command. */
    public function dispatchPlayer(ClientSession $client, string $line): void
    {
        $sender = new PlayerCommandSender($this->server, $client);
        if (!$sender->isActive()) {
            return;
        }
        try {
            $event = new PlayerCommandEvent($sender->getPlayer(), $client, $line);
            $this->server->getEventManager()->dispatch($event);
            if (!$event->isCancelled() && $sender->isActive()) {
                $this->dispatch($sender, $event->getCommand());
            }
        } catch (InvalidArgumentException $error) {
            $sender->sendMessage($error->getMessage());
        } catch (Throwable $error) {
            echo '[COMMAND ERROR] Player command event failed: '
                . self::safeLog($error->getMessage()) . PHP_EOL;
            $sender->sendMessage('Command failed.');
        }
    }

    public function dispatch(CommandSender $sender, string $line): void
    {
        if ($sender->getServer() !== $this->server) {
            throw new LogicException('Command sender belongs to a different server.');
        }
        if ($sender instanceof PlayerCommandSender && !$sender->isActive()) {
            return;
        }
        $entry = null;
        try {
            [$name, $args] = CommandLine::parse($line, $sender instanceof ConsoleCommandSender ? 1024 : 256);
            $entry = $this->lookup($name);
            if ($entry === null) {
                $sender->sendMessage('Unknown command. Type /help.');
                return;
            }
            if (!$this->canExecute($sender, $name)) {
                $sender->sendMessage('You do not have permission to use this command.');
                return;
            }
            $entry['command']->execute($sender, $args);
        } catch (InvalidArgumentException | RuntimeException $error) {
            // Core validation failures are intended as user-facing feedback;
            // plugin failures should not reveal internal details to players.
            if ($entry === null || $entry['owner'] === null || $sender instanceof ConsoleCommandSender) {
                $sender->sendMessage($error->getMessage());
            } else {
                echo '[COMMAND ERROR] ' . self::safeLog($error->getMessage()) . PHP_EOL;
                $sender->sendMessage('Command failed.');
            }
        } catch (Throwable $error) {
            echo '[COMMAND ERROR] ' . self::safeLog($error->getMessage()) . PHP_EOL;
            $sender->sendMessage('Command failed. Check the server console.');
        }
    }

    private function lookup(string $name): ?array
    {
        $name = CommandLine::name($name);
        $canonical = $this->names[$name] ?? null;
        if ($canonical === null) {
            return null;
        }
        $entry = $this->commands[$canonical] ?? null;
        if ($entry === null || ($entry['owner'] !== null && !$entry['owner']->isEnabled())) {
            return null;
        }
        return $entry;
    }

    private static function safeLog(string $text): string
    {
        return preg_replace('/[\x00-\x1F\x7F]/', '', $text) ?? 'Command failed';
    }
}
