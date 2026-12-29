<?php

declare(strict_types=1);

namespace TerrariZ\Plugin;

use RuntimeException;
use TerrariZ\Server\Server;
use TerrariZ\Utils\Config;
use TerrariZ\Utils\PluginLogger;

abstract class PluginBase implements Plugin
{
    private bool $loaded = false;
    private bool $enabled = false;
    private ?Config $config = null;
    private readonly PluginLogger $logger;

    final public function __construct(
        private readonly Server $server,
        private readonly PluginDescription $description,
        private readonly string $pluginFolder,
        private readonly string $dataFolder
    ) {
        $this->logger = new PluginLogger($description->name);
    }

    final public function getName(): string { return $this->description->name; }
    final public function getDescription(): PluginDescription { return $this->description; }
    final public function getServer(): Server { return $this->server; }
    final public function getDataFolder(): string { return $this->dataFolder; }
    final public function getLogger(): PluginLogger { return $this->logger; }
    final public function isEnabled(): bool { return $this->enabled; }

    protected function onLoad(): void {}
    protected function onEnable(): void {}
    protected function onDisable(): void {}

    /** @internal Lifecycle methods are invoked by PluginManager. */
    final public function load(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->onLoad();
        $this->loaded = true;
    }

    /** @internal */
    final public function enable(): void
    {
        if ($this->enabled) {
            return;
        }
        if (!$this->loaded) {
            throw new RuntimeException('Plugin must be loaded first.');
        }
        // Listener registration from onEnable() requires the enabled state.
        $this->enabled = true;
        $this->onEnable();
    }

    /** @internal */
    final public function disable(): void
    {
        if (!$this->enabled) {
            return;
        }
        $this->enabled = false;
        $this->onDisable();
    }

    final public function saveDefaultConfig(): void
    {
        $destination = $this->dataFolder . '/config.json';
        if (is_file($destination)) {
            return;
        }
        $source = $this->pluginFolder . '/resources/config.json';
        if (is_file($source)) {
            if (!copy($source, $destination)) {
                throw new RuntimeException('Unable to copy default configuration.');
            }
        } else {
            (new Config($destination))->save();
        }
        $this->config = null;
    }

    final public function getConfig(): Config
    {
        return $this->config ??= new Config($this->dataFolder . '/config.json');
    }

    final public function saveConfig(): void { $this->getConfig()->save(); }
    final public function reloadConfig(): void { $this->getConfig()->reload(); }
}
