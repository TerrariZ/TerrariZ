<?php

declare(strict_types=1);

namespace TerrariZ\Event\Server;

use TerrariZ\Event\Event;
use TerrariZ\Server\Server;

final class ServerStopEvent extends Event
{
    public function __construct(
        private readonly Server $server
    ) {}

    public function getServer(): Server
    {
        return $this->server;
    }
}