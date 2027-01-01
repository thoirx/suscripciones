<?php

/* Nota de aprendizaje. Registra acciones administrativas y ofrece una lectura con datos minimizados para su supervisión. */

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccessAudit
{
    /** La consulta solo presenta acciones con etiquetas y tipos definidos por la aplicación. */
    private const EVENTS = [
        'user.login' => 'access', 'user.verify' => 'access',
        'user.reset-password' => 'security', 'user.change-password' => 'security',
        'user.email-change' => 'security', 'user.session-revoked' => 'security',
        'user.bootstrap-sysop' => 'users', 'user.approve' => 'users', 'user.suspend' => 'users',
        'user.restore' => 'users', 'user.ban' => 'users', 'user.rank' => 'users',
        'registration.policy' => 'configuration', 'approval.policy' => 'configuration',
        'configuration.settings' => 'configuration',
        'rank.permissions.update' => 'permissions',
        'catalog.category.save' => 'catalog', 'catalog.service.save' => 'catalog',
        'catalog.logo.submit' => 'catalog', 'catalog.logo.enrich' => 'catalog',
        'catalog.logo.approve' => 'catalog', 'catalog.logo.publish_initial' => 'catalog',
        'catalog.logo.reject' => 'catalog', 'catalog.logo.withdraw' => 'catalog', 'catalog.logo.restore' => 'catalog',
        'catalog.logo.repair_credit' => 'catalog', 'catalog.logo.rollback_initial' => 'catalog',
        'catalog.local.show' => 'catalog', 'catalog.local.hide' => 'catalog',
        'telegram.link' => 'operations', 'telegram.revoke' => 'operations', 'telegram.test' => 'operations',
        'inbox.read-state' => 'operations',
        'operations.requested' => 'operations', 'operations.finished' => 'operations',
    ];

    /** El ensayo de retención se limita a registros independientes de identidad y acceso. */
    private const PREVIEW_ACTIONS = ['user.login', 'user.verify', 'user.reset-password', 'user.change-password',
        'user.email-change', 'user.session-revoked'];

    public static function types(): array
    {
        return ['access', 'security', 'operations', 'catalog', 'configuration', 'users', 'permissions'];
    }

    /** Comparte selección y orden entre la página y el CSV, sin leer cambios, cuentas ni destinos. */
    public function eventRows(string $query, ?string $type): Builder
    {
        $actions = $type === null ? self::EVENTS : array_filter(self::EVENTS, fn (string $group) => $group === $type);
        $rows = DB::table('audit_logs')->select(['action', 'created_at', 'result'])
            ->selectRaw('actor_id IS NOT NULL AS has_actor')
            ->whereIn(DB::raw('HEX(action)'), $this->actionBytes(array_keys($actions)));

        if ($query !== '') {
            $normalize = static fn (string $text): string => Str::lower(Str::transliterate($text));
            $needle = $normalize($query);
            $matches = static fn (string $text): bool => str_contains($normalize($text), $needle);
            $matchesLabel = static fn (string $key): bool => $matches(__($key, [], 'es')) || $matches(__($key, [], 'en'));
            $eventMatches = array_keys(array_filter($actions, fn (string $group, string $action): bool =>
                $matchesLabel('admin_audit.actions.'.str_replace('.', '_', $action)) || $matchesLabel('admin_audit.types.'.$group),
                ARRAY_FILTER_USE_BOTH));
            $rows->where(function (Builder $search) use ($eventMatches, $matchesLabel): void {
                $search->whereIn('action', $eventMatches);
                if ($matchesLabel('admin_audit.actor_account')) {
                    $search->orWhereNotNull('actor_id');
                }
                if ($matchesLabel('admin_audit.actor_unassigned')) {
                    $search->orWhereNull('actor_id');
                }
            });
        }

        return $rows->latest('created_at')->latest('id');
    }

    /** Los textos proceden de traducciones y los resultados de una lista cerrada. */
    public function presentEvent(object $row): array
    {
        return [
            'title' => __('admin_audit.actions.'.str_replace('.', '_', $row->action)),
            'type' => self::EVENTS[$row->action],
            'actor' => __($row->has_actor ? 'admin_audit.actor_account' : 'admin_audit.actor_unassigned'),
            'date' => CarbonImmutable::parse($row->created_at, 'UTC'),
            'result' => __('admin_audit.results.'.match ($row->result) {
                'ok', 'failed', 'denied' => $row->result,
                default => 'recorded',
            }),
        ];
    }

    /** Selección temporal acotada para la propuesta de retención. Solo prepara un SELECT. */
    public function retentionBatch(CarbonImmutable $before, int $size): Builder
    {
        return DB::table('audit_logs')->whereIn(DB::raw('HEX(action)'), $this->actionBytes(self::PREVIEW_ACTIONS))
            ->where('created_at', '<', $before->utc())->orderBy('created_at')->orderBy('id')->limit($size);
    }

    /** Compara códigos por bytes, con el mismo criterio en MariaDB y SQLite. */
    private function actionBytes(array $actions): array
    {
        return array_map(static fn (string $action): string => strtoupper(bin2hex($action)), $actions);
    }

    /**
     * El resumen solo necesita una acción conocida y su fecha. Excluye actores,
     * identificadores y cambios registrados, incluso para una sesión administrativa.
     */
    public function overviewEvents(CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        return DB::table('audit_logs')->whereIn('action', [
            'user.login', 'user.verify', 'user.approve', 'user.suspend', 'user.restore', 'user.rank',
            'catalog.category.save', 'catalog.service.save', 'approval.policy', 'registration.policy',
        ])->where('created_at', '>=', $from)->where('created_at', '<', $to)
            ->latest('created_at')->latest('id')->limit(12)->get(['action', 'created_at']);
    }

    public function record(?User $actor, string $action, string $target, ?int $id = null, array $changes = [], string $result = 'ok'): int
    {
        return DB::table('audit_logs')->insertGetId([
            'actor_id' => $actor?->id,
            'target_type' => $target,
            'target_id' => $id,
            'action' => $action,
            'result' => $result,
            'changes' => $changes ? json_encode($changes, JSON_THROW_ON_ERROR) : null,
            'request_id' => (string) Str::uuid(),
            'created_at' => now(),
        ]);
    }
}
