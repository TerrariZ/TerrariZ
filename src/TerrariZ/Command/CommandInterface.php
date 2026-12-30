<?php
declare(strict_types=1);

namespace TerrariZ\Command;

interface CommandInterface
{
    public function getName(): string;
    public function getDescription(): string;
    public function getUsage(): string;
    public function getPermission(): string;
    /** @return string[] */
    public function getAliases(): array;
    public function isConsoleOnly(): bool;
    /** @param string[] $args */
    public function execute(CommandSender $sender, array $args): void;
}
