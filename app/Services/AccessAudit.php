<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessAudit
{
    public function record(?User $actor, string $action, string $target, ?int $id = null, array $changes = []): int
    {
        return DB::table('audit_logs')->insertGetId([
            'actor_id' => $actor?->id,
            'target_type' => $target,
            'target_id' => $id,
            'action' => $action,
            'changes' => $changes ? json_encode($changes, JSON_THROW_ON_ERROR) : null,
            'request_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
