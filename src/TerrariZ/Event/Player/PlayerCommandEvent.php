<?php
declare(strict_types=1);

namespace TerrariZ\Event\Player;

use TerrariZ\Command\CommandLine;
use TerrariZ\Event\Cancellable;
use TerrariZ\Network\ClientSession;
use TerrariZ\Player\Player;

final class PlayerCommandEvent extends PlayerEvent implements Cancellable
{
    private bool $cancelled = false;
    private string $command;

    public function __construct(Player $player, ClientSession $client, string $command)
    {
        parent::__construct($player, $client);
        $this->setCommand($command);
    }
    public function getCommand(): string { return $this->command; }
    public function setCommand(string $command): void
    {
        CommandLine::parse($command, 256);
        $this->command = $command;
    }
    public function isCancelled(): bool { return $this->cancelled; }
    public function setCancelled(bool $cancelled = true): void { $this->cancelled = $cancelled; }
}
