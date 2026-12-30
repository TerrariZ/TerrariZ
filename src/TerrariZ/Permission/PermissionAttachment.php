<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

use LogicException;
use TerrariZ\Plugin\Plugin;

final class PermissionAttachment
{
    /** @var array<string, bool> */
    private array $permissions = [];
    private bool $active = true;

    /** @internal Create attachments through PermissionManager or Player. */
    public function __construct(private readonly Plugin $plugin) {}

    public function getPlugin(): Plugin
    {
        return $this->plugin;
    }

    public function isActive(): bool
    {
        return $this->active && $this->plugin->isEnabled();
    }

    /** @return array<string, bool> */
    public function getPermissions(): array
    {
        return $this->isActive() ? $this->permissions : [];
    }

    public function setPermission(string $permission, bool $value): void
    {
        $this->requireActive();
        $this->permissions[Permission::normalize($permission)] = $value;
    }

    public function unsetPermission(string $permission): void
    {
        $this->requireActive();
        unset($this->permissions[Permission::normalize($permission)]);
    }

    public function remove(): void
    {
        $this->active = false;
        $this->permissions = [];
    }

    private function requireActive(): void
    {
        if (!$this->isActive()) {
            throw new LogicException('Permission attachment is no longer active.');
        }
    }
}
