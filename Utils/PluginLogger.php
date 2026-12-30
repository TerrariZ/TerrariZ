<?php

declare(strict_types=1);

namespace TerrariZ\Utils;

final class PluginLogger
{
    public function __construct(private readonly string $name) {}

    public function info(string $message): void { $this->write('INFO', $message); }
    public function warning(string $message): void { $this->write('WARNING', $message); }
    public function error(string $message): void { $this->write('ERROR', $message); }

    private function write(string $level, string $message): void
    {
        $safe = preg_replace('/[\x00-\x1f\x7f]/', ' ', $message) ?? '';
        echo "[{$this->name}] [{$level}] {$safe}" . PHP_EOL;
    }
}
