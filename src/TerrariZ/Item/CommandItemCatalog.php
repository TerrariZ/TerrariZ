<?php
declare(strict_types=1);

namespace TerrariZ\Item;

use RuntimeException;

/** Read the user's extracted ID map, not guessed ID ranges or max stacks. */
final class CommandItemCatalog
{
    /** @var array<int,string> */
    private array $names = [];
    /** @var array<string,int> */
    private array $ids = [];
    /** @var array<int,int> */
    private array $limits = [];

    public function __construct(string $idFile, string $limitFile)
    {
        $data = self::readObject($idFile);
        foreach (get_object_vars($data) as $name => $id) {
            if (!is_int($id)) {
                throw new RuntimeException('Invalid item ID catalog entry.');
            }
            // Legacy negative IDs and the empty item are not grantable.
            if ($id <= 0) {
                continue;
            }
            if ($id > 32767 || !is_string($name) || $name === '') {
                throw new RuntimeException('Item ID outside packet range.');
            }
            $key = self::key($name);
            if ((isset($this->ids[$key]) && $this->ids[$key] !== $id)) {
                throw new RuntimeException("Ambiguous item catalog name: {$name}");
            }
            $this->ids[$key] = $id;
            $this->names[$id] ??= $name;
        }
        if ($this->names === []) {
            throw new RuntimeException('Item catalog contains no grantable IDs.');
        }
        // Only administrator-verified limits belong here. In the absence of
        // metadata, retain ItemManager's known compatibility limits.
        if (is_file($limitFile)) {
            foreach (get_object_vars(self::readObject($limitFile)) as $item => $limit) {
                $id = $this->resolve((string)$item);
                if (!is_int($limit) || $limit < 1 || $limit > 9999) {
                    throw new RuntimeException("Invalid maximum stack for {$item}.");
                }
                $this->limits[$id] = $limit;
            }
        }
    }

    public function resolve(string $input): int
    {
        $input = trim($input);
        if (ctype_digit($input)) {
            $id = (int) $input;
            if (isset($this->names[$id])) {
                return $id;
            }
        } elseif (isset($this->ids[self::key($input)])) {
            return $this->ids[self::key($input)];
        }
        throw new RuntimeException('Unknown item name or ID.');
    }

    public function name(int $id): string
    {
        return $this->names[$id] ?? throw new RuntimeException('Unknown item ID.');
    }

    public function maxStack(int $id): int
    {
        $this->name($id);
        return $this->limits[$id] ?? (ItemManager::validStack($id, 9999) ? 9999 : 1);
    }

    private static function key(string $name): string
    {
        return strtolower(str_replace([' ', '_', '-'], '', $name));
    }

    private static function readObject(string $file): object
    {
        if (!is_file($file)) {
            throw new RuntimeException("Missing item data: {$file}");
        }
        $json = file_get_contents($file);
        if ($json === false) {
            throw new RuntimeException("Unable to read item data: {$file}");
        }
        $data = json_decode($json, false, 512, JSON_THROW_ON_ERROR);
        if (!is_object($data)) {
            throw new RuntimeException("Expected an item JSON object: {$file}");
        }
        return $data;
    }
}
