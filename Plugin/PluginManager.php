<?php

declare(strict_types=1);

namespace TerrariZ\Plugin;

use RuntimeException;
use Throwable;
use TerrariZ\Event\EventManager;
use TerrariZ\Event\Listener;
use TerrariZ\Server\Server;
use TerrariZ\Utils\PluginLogger;

final class PluginManager
{
    public const API_VERSION = '1.0.0-alpha.2';

    private readonly PluginLoader $loader;
    private readonly EventManager $events;
    private readonly PluginLogger $logger;

    /** @var array<string, PluginBase> */
    private array $plugins = [];
    private array $enabledOrder = [];
    private bool $started = false;

    public function __construct(
        private readonly Server $server,
        private readonly string $pluginDirectory,
        private readonly string $dataDirectory
    ) {
        $this->loader = new FolderPluginLoader();
        $this->events = new EventManager();
        $this->logger = new PluginLogger('PLUGIN');
    }

    public function getEventManager(): EventManager { return $this->events; }

    public function getPlugin(string $name): ?PluginBase
    {
        return $this->plugins[strtolower($name)] ?? null;
    }

    /** @return array<string, PluginBase> */
    public function getPlugins(): array { return $this->plugins; }

    public function registerEvents(Listener $listener, Plugin $plugin): void
    {
        if ($this->getPlugin($plugin->getName()) !== $plugin) {
            throw new RuntimeException('Listener owner is not a managed plugin.');
        }
        $this->events->registerEvents($listener, $plugin);
    }

    /** Discover and load/enable POSTWORLD plugins, in dependency order. */
    public function start(): void
    {
        if ($this->started) {
            throw new RuntimeException('Plugin manager cannot be restarted. Restart TerrariZ.');
        }
        $this->started = true;
        $this->ensureDirectory($this->pluginDirectory);
        $this->ensureDirectory($this->dataDirectory);

        $pending = [];
        $duplicates = [];
        $directories = scandir($this->pluginDirectory);
        if ($directories === false) {
            throw new RuntimeException('Unable to list plugin directory.');
        }

        foreach ($directories as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $folder = $this->pluginDirectory . '/' . $entry;
            if (!is_dir($folder) || !is_file($folder . '/plugin.json')) {
                continue;
            }
            try {
                $description = PluginDescription::fromFile($folder . '/plugin.json');
                $key = strtolower($description->name);
                if (isset($duplicates[$key])) {
                    continue;
                }
                if (isset($pending[$key])) {
                    unset($pending[$key]);
                    $duplicates[$key] = true;
                    $this->logger->error("Duplicate plugin name {$description->name}; both rejected.");
                    continue;
                }
                $pending[$key] = [$description, $folder];
            } catch (Throwable $error) {
                $this->logger->error("Skipping {$entry}: " . $error->getMessage());
            }
        }
        ksort($pending);
        $this->logger->info('Discovered ' . count($pending) . ' plugin(s). API ' . self::API_VERSION);

        while ($pending !== []) {
            $ready = [];
            $progress = false;
            foreach ($pending as $key => [$description, $folder]) {
                $waiting = false;
                foreach ($description->depend as $dependency) {
                    if ($this->getPlugin($dependency)?->isEnabled()) {
                        continue;
                    }
                    if (!isset($pending[$dependency])) {
                        $this->logger->error("Skipping {$description->name}: required dependency {$dependency} unavailable.");
                        unset($pending[$key]);
                        $progress = true;
                        continue 2;
                    }
                    $waiting = true;
                }
                if (!$waiting) {
                    $ready[$key] = [$description, $folder];
                }
            }

            if ($ready === []) {
                if ($progress) {
                    continue;
                }
                foreach ($pending as [$description]) {
                    $this->logger->error("Skipping {$description->name}: circular or blocked required dependencies.");
                }
                break;
            }

            // Prefer plugins whose optional dependencies have completed.
            // If soft dependencies conflict or form a cycle, use sorted order.
            $selected = array_key_first($ready);
            foreach ($ready as $key => [$description]) {
                $blocked = false;
                foreach ($description->softDepend as $dependency) {
                    if (isset($pending[$dependency])) {
                        $blocked = true;
                        break;
                    }
                }
                if (!$blocked) {
                    $selected = $key;
                    break;
                }
            }
            [$description, $folder] = $ready[$selected];
            unset($pending[$selected]);
            $plugin = null;
            try {
                $plugin = $this->loader->load(
                    $this->server, $description, $folder,
                    $this->dataDirectory . '/' . $description->name
                );
                $this->plugins[$selected] = $plugin;
                $this->logger->info("Loading {$description->name} v{$description->version}");
                $plugin->load();
                $plugin->enable();
                $this->enabledOrder[] = $selected;
                $this->logger->info("Enabled {$description->name}");
            } catch (Throwable $error) {
                $this->logger->error("Failed to enable {$description->name}: " . $error->getMessage());
                if ($plugin !== null) {
                    $this->disableOne($plugin);
                }
                unset($this->plugins[$selected]);
            }
        }

        $this->logger->info('Enabled ' . count($this->enabledOrder) . ' plugin(s).');
    }

    public function shutdown(): void
    {
        foreach (array_reverse($this->enabledOrder) as $key) {
            $this->disableOne($this->plugins[$key]);
        }
        $this->enabledOrder = [];
    }

    private function disableOne(PluginBase $plugin): void
    {
        try {
            $plugin->disable();
        } catch (Throwable $error) {
            $this->logger->error("Disable failed for {$plugin->getName()}: " . $error->getMessage());
        } finally {
            $this->server->getPermissionManager()->unregisterPlugin($plugin);
            $this->server->getCommandManager()->unregisterPlugin($plugin);
            $this->events->unregisterPlugin($plugin);
        }
    }

    private function ensureDirectory(string $directory): void
    {
        if (!is_dir($directory) && !mkdir($directory, 0775, true) && !is_dir($directory)) {
            throw new RuntimeException("Unable to create {$directory}");
        }
    }
}
