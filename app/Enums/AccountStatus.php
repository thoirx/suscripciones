<?php

namespace App\Enums;

enum AccountStatus: string
{
    case Verification = 'pending_verification';
    case Approval = 'pending_approval';
    case Active = 'active';
    case Suspended = 'suspended';
    case Banned = 'banned';

    public function restricted(): bool
    {
        return $this === self::Suspended || $this === self::Banned;
    }
}
