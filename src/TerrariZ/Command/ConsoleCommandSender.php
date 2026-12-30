<?php
declare(strict_types=1);

namespace TerrariZ\Command;

use TerrariZ\Server\Server;

final class ConsoleCommandSender implements CommandSender
{
    private bool $stopRequested = false;

    public function __construct(private readonly Server $server) {}
    public function getName(): string { return 'CONSOLE'; }
    public function getServer(): Server { return $this->server; }
    public function hasPermission(string $permission): bool { return true; }
    public function isConsole(): bool { return true; }
    public function sendMessage(string $message): void
    {
        // Keep terminal output free of control sequences; preserve newlines.
        echo preg_replace('/[\x00-\x09\x0B-\x1F\x7F]/', '', $message) . PHP_EOL;
    }
    public function requestStop(): void { $this->stopRequested = true; }
    public function isStopRequested(): bool { return $this->stopRequested; }
}
