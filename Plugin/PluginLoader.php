<?php

declare(strict_types=1);

namespace TerrariZ\Plugin;

use TerrariZ\Server\Server;

interface PluginLoader
{
    public function load(Server $server, PluginDescription $description, string $folder, string $dataFolder): PluginBase;
}
