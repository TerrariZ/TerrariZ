<?php

declare(strict_types=1);

namespace TerrariZ\Permission;

enum PermissionDefault: string
{
    case EVERYONE = 'true';
    case NOBODY = 'false';
    case OP = 'op';
    case NOT_OP = 'notop';

    public function grants(bool $operator): bool
    {
        return match ($this) {
            self::EVERYONE => true,
            self::NOBODY => false,
            self::OP => $operator,
            self::NOT_OP => !$operator,
        };
    }
}
