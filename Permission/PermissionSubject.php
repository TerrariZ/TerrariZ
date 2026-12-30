<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

/** @internal Server-owned state for one connected player object. */
final class PermissionSubject
{
    public ?string $accountId = null;
    public ?bool $operatorOverride = null;

    /** @var array<string, bool> */
    public array $rules = [];

    /** @var array<int, PermissionAttachment> */
    public array $attachments = [];
}
