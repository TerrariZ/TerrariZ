<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

use TerrariZ\Plugin\Plugin;

interface Permissible
{
    public function hasPermission(string $permission): bool;
    public function isOp(): bool;
    public function setOp(bool $value): void;
    public function addAttachment(
        Plugin $plugin,
        ?string $permission = null,
        bool $value = true
    ): PermissionAttachment;
    public function removeAttachment(PermissionAttachment $attachment): void;
}
