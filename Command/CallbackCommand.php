<?php
declare(strict_types=1);

namespace TerrariZ\Command;

use Closure;

final class CallbackCommand implements CommandInterface
{
    /** @param string[] $aliases */
    public function __construct(
        private readonly string $name,
        private readonly string $description,
        private readonly string $usage,
        private readonly string $permission,
        private readonly Closure $handler,
        private readonly array $aliases = [],
        private readonly bool $consoleOnly = false
    ) {}
    public function getName(): string { return $this->name; }
    public function getDescription(): string { return $this->description; }
    public function getUsage(): string { return $this->usage; }
    public function getPermission(): string { return $this->permission; }
    public function getAliases(): array { return $this->aliases; }
    public function isConsoleOnly(): bool { return $this->consoleOnly; }
    public function execute(CommandSender $sender, array $args): void
    {
        ($this->handler)($sender, $args);
    }
}
