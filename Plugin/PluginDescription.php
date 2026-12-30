<?php

declare(strict_types=1);

namespace TerrariZ\Plugin;

use RuntimeException;

final class PluginDescription
{
    /** @param list<string> $api
     *  @param list<string> $depend
     *  @param list<string> $softDepend
     */
    private function __construct(
        public readonly string $name,
        public readonly string $main,
        public readonly string $version,
        public readonly array $api,
        public readonly array $depend,
        public readonly array $softDepend,
        public readonly string $author,
        public readonly string $description
    ) {}

    public static function fromFile(string $path): self
    {
        $contents = file_get_contents($path);
        if ($contents === false) {
            throw new RuntimeException('Unable to read plugin.json.');
        }

        $data = json_decode($contents, false, 64, JSON_THROW_ON_ERROR);
        if (!$data instanceof \stdClass) {
            throw new RuntimeException('plugin.json must contain a JSON object.');
        }

        $name = self::requiredString($data, 'name');
        if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $name)) {
            throw new RuntimeException('Invalid plugin name.');
        }

        $main = self::requiredString($data, 'main');
        $parts = explode('\\', $main);
        if (count($parts) < 2 || strcasecmp($parts[0], 'TerrariZ') === 0) {
            throw new RuntimeException('Plugin main must use a non-TerrariZ namespace.');
        }

        foreach ($parts as $part) {
            if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $part)) {
                throw new RuntimeException('Invalid plugin main class.');
            }
        }

        $api = self::stringList($data->api ?? null, 'api');
        if (!in_array(PluginManager::API_VERSION, $api, true)) {
            throw new RuntimeException('Incompatible API; required ' . PluginManager::API_VERSION);
        }

        // Version one only supports plugins after the world has loaded.
        if (($data->load ?? 'POSTWORLD') !== 'POSTWORLD') {
            throw new RuntimeException('Only POSTWORLD plugins are supported.');
        }

        $depend = self::dependencies($data->depend ?? [], 'depend', $name);
        $softDepend = self::dependencies($data->softdepend ?? [], 'softdepend', $name);

        return new self(
            $name,
            $main,
            self::requiredString($data, 'version'),
            $api,
            $depend,
            $softDepend,
            is_string($data->author ?? null) ? $data->author : '',
            is_string($data->description ?? null) ? $data->description : ''
        );
    }

    private static function requiredString(\stdClass $data, string $key): string
    {
        $value = $data->{$key} ?? null;
        if (!is_string($value) || trim($value) === '' || str_contains($value, "\0")) {
            throw new RuntimeException("Missing or invalid manifest field: {$key}");
        }
        return $value;
    }

    /** @return list<string> */
    private static function stringList(mixed $value, string $key): array
    {
        if (!is_array($value) || !array_is_list($value)) {
            throw new RuntimeException("Manifest {$key} must be an array of strings.");
        }
        foreach ($value as $item) {
            if (!is_string($item) || trim($item) === '') {
                throw new RuntimeException("Invalid entry in manifest {$key}.");
            }
        }
        return $value;
    }

    /** @return list<string> */
    private static function dependencies(mixed $value, string $key, string $self): array
    {
        $result = [];
        foreach (self::stringList($value, $key) as $item) {
            if (!preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,63}$/D', $item)
                || strcasecmp($item, $self) === 0) {
                throw new RuntimeException("Invalid or self-referential {$key}: {$item}");
            }
            $result[] = strtolower($item);
        }
        return array_values(array_unique($result));
    }
}
