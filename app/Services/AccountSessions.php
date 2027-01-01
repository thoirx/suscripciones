<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Consulta sesiones vigentes del titular y retira una sesión remota de la tabla de Laravel. */
final class AccountSessions
{
    /** La lista es verificable con el gestor de base de datos configurado en Nova. */
    public function available(): bool
    {
        return config('session.driver') === 'database';
    }

    /** Entrega metadatos mínimos y una referencia para el formulario. El ID real queda en el servidor. */
    public function forOwner(User $owner, string $currentId): array
    {
        if (! $this->available()) {
            return [];
        }

        return $this->live($owner)->select('id', 'user_agent', 'last_activity')
            ->orderByDesc('last_activity')->orderBy('id')->get()->map(function ($row) use ($owner, $currentId): array {
                $agent = $row->user_agent ?? '';
                $current = $row->id === $currentId;

                return [
                    'current' => $current,
                    'reference' => $current ? null : $this->reference($owner, $row->id),
                    'mobile' => (bool) preg_match('/Android|Mobile|iPhone|iPad/i', $agent),
                    'browser' => match (true) {
                        (bool) preg_match('/Edg(?:A|iOS)?\//', $agent) => 'Edge',
                        (bool) preg_match('/Firefox\/|FxiOS\//', $agent) => 'Firefox',
                        (bool) preg_match('/Chrome\/|CriOS\//', $agent) => 'Chrome',
                        str_contains($agent, 'Safari/') => 'Safari',
                        default => null,
                    },
                    'platform' => match (true) {
                        str_contains($agent, 'Android') => 'Android',
                        str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
                        str_contains($agent, 'Windows') => 'Windows',
                        str_contains($agent, 'Macintosh') => 'macOS',
                        str_contains($agent, 'Linux') => 'Linux',
                        default => null,
                    },
                    'activity' => (int) $row->last_activity,
                ];
            })->sortByDesc('current')->values()->all();
    }

    /** Busca solo entre sesiones del titular. El borrado sigue sujeto a la misma titularidad y vigencia. */
    public function revoke(User $owner, string $currentId, string $reference): bool
    {
        $other = $this->live($owner)->where('id', '<>', $currentId);
        foreach ((clone $other)->pluck('id') as $id) {
            if (hash_equals($this->reference($owner, $id), $reference)) {
                return $other->where('id', $id)->delete() === 1;
            }
        }

        return false;
    }

    private function live(User $owner): Builder
    {
        return DB::connection(config('session.connection'))->table(config('session.table'))
            ->where('user_id', $owner->id)
            ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime'))->timestamp);
    }

    /** Referencia opaca vinculada al titular y separada de otros usos de la clave de la aplicación. */
    private function reference(User $owner, string $id): string
    {
        return hash_hmac('sha256', "profile-session:{$owner->id}:{$id}", config('app.key'));
    }
}
