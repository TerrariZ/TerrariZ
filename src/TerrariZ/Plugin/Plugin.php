<?php

declare(strict_types=1);

namespace TerrariZ\Plugin;

use TerrariZ\Server\Server;
use TerrariZ\Utils\PluginLogger;

interface Plugin
{
    public function getName(): string;
    public function getDescription(): PluginDescription;
    public function getServer(): Server;
    public function getDataFolder(): string;
    public function getLogger(): PluginLogger;
    public function isEnabled(): bool;
}
