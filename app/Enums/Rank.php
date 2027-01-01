<?php

/* Nota de aprendizaje. Define los rangos y el máximo de capacidades que pueden ejercer. Operaciones requiere una concesión específica. */

namespace App\Enums;

enum Rank: string
{
    case User = 'user';
    case Premium = 'premium';
    case Moderator = 'moderator';
    case Administrator = 'administrator';
    case SysOp = 'sysop';

    public function level(): int
    {
        return match ($this) {
            self::User => 1,
            self::Premium => 2,
            self::Moderator => 3,
            self::Administrator => 4,
            self::SysOp => 5,
        };
    }

    public function canConfigurePermissions(): bool
    {
        return $this === self::Moderator || $this === self::Administrator;
    }

    public function permissions(): array
    {
        return match ($this) {
            self::User, self::Premium => [],
            self::Moderator => ['manage-users', 'suspend-users'],
            self::Administrator => ['manage-users', 'suspend-users', 'approve-users', 'approval-policy', 'manage-catalog'],
            self::SysOp => ['manage-users', 'suspend-users', 'approve-users', 'approval-policy', 'manage-catalog', 'manage-ranks', 'operate-jobs'],
        };
    }
}
