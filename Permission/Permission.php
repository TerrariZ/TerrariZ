<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

use InvalidArgumentException;

final class Permission
{
    public readonly string $name;

    /** @var array<string, bool> */
    public readonly array $children;

    /** @param array<string, bool> $children */
    public function __construct(
        string $name,
        public readonly string $description = '',
        public readonly PermissionDefault $default = PermissionDefault::NOBODY,
        array $children = []
    ) {
        $this->name = self::normalize($name, false);
        $normalized = [];
        foreach ($children as $child => $value) {
            if (!is_string($child) || !is_bool($value)) {
                throw new InvalidArgumentException('Permission children must be node => bool.');
            }
            $node = self::normalize($child, false);
            if (array_key_exists($node, $normalized)) {
                throw new InvalidArgumentException("Duplicate child permission: {$node}");
            }
            $normalized[$node] = $value;
        }
        $this->children = $normalized;
    }

    public static function normalize(string $name, bool $allowWildcard = true): string
    {
        $name = strtolower($name);
        if ($name === '*' && $allowWildcard) {
            return $name;
        }
        $pattern = $allowWildcard
            ? '/\A[a-z0-9_-]+(?:\.[a-z0-9_-]+)*(?:\.\*)?\z/'
            : '/\A[a-z0-9_-]+(?:\.[a-z0-9_-]+)*\z/';
        if (strlen($name) > 128
            || preg_match('/\A-?[0-9]+\z/', $name) === 1
            || preg_match($pattern, $name) !== 1) {
            throw new InvalidArgumentException("Invalid permission node: {$name}");
        }

        return $name;
    }
}
