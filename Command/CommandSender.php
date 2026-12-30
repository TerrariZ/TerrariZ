<?php
declare(strict_types=1);

namespace TerrariZ\Command;

use TerrariZ\Server\Server;

interface CommandSender
{
    public function getName(): string;
    public function getServer(): Server;
    public function hasPermission(string $permission): bool;
    public function isConsole(): bool;
    public function sendMessage(string $message): void;
}
