<?php

declare(strict_types=1);

namespace TerrariZ\Utils;

use RuntimeException;

final class Config
{
    private array $data = [];

    public function __construct(private readonly string $path)
    {
        $this->reload();
    }

    public function reload(): void
    {
        if (!is_file($this->path)) {
            $this->data = [];
            return;
        }
        $contents = file_get_contents($this->path);
        if ($contents === false) {
            throw new RuntimeException('Unable to read configuration.');
        }
        $value = json_decode($contents, false, 64, JSON_THROW_ON_ERROR);
        if (!$value instanceof \stdClass) {
            throw new RuntimeException('Configuration must be a JSON object.');
        }
        $this->data = json_decode($contents, true, 64, JSON_THROW_ON_ERROR);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return array_key_exists($key, $this->data) ? $this->data[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function getAll(): array { return $this->data; }

    public function save(): void
    {
        $json = json_encode((object) $this->data,
            JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR
        ) . PHP_EOL;
        $temporary = tempnam(dirname($this->path), 'config-');
        if ($temporary === false) {
            throw new RuntimeException('Unable to create configuration temporary file.');
        }
        try {
            if (file_put_contents($temporary, $json, LOCK_EX) !== strlen($json)
                || !rename($temporary, $this->path)) {
                throw new RuntimeException('Unable to save configuration.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }
}
