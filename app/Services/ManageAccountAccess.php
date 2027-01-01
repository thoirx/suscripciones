<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Notifications\AccountApproved;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class ManageAccountAccess
{
    public const POLICY = 'manual_approval';
    public const REGISTRATION = 'registration_open';

    public function __construct(private AccessAudit $audit) {}

    public function lockPolicy(): bool
    {
        return DB::table('settings')->where('key', self::POLICY)->lockForUpdate()->sole()->value === '1';
    }

    public static function registrationOpen(): bool
    {
        return DB::table('settings')->where('key', self::REGISTRATION)->value('value') !== '0';
    }

    /** Lee las dos políticas del resumen en una sola consulta para que coincidan formulario y revisión. */
    public function policies(bool $locked = false): array
    {
        $rows = DB::table('settings')->whereIn('key', [self::REGISTRATION, self::POLICY])->orderBy('key');
        $values = ($locked ? $rows->lockForUpdate() : $rows)->pluck('value', 'key');

        return [
            'registration' => $values->get(self::REGISTRATION, '1') !== '0',
            'approval' => $values->get(self::POLICY) === '1',
        ];
    }

    /** El resumen identifica solo el par de políticas que el operador puede consultar. */
    public static function policyRevision(array $current): string
    {
        return hash('sha256', json_encode($current, JSON_THROW_ON_ERROR));
    }

    /** Guarda una decisión delegada confirmada bajo la misma barrera que usa el panel global. */
    public function updatePolicy(User $actor, string $policy, bool $enabled, string $revision): void
    {
        DB::transaction(function () use ($actor, $policy, $enabled, $revision): void {
            $this->lockPolicy();
            Gate::forUser($actor->fresh())->authorize('approval-policy');
            // Se relee después de adquirir el bloqueo, antes de escribir el ajuste o registrar el evento.
            $current = $this->policies(locked: true);
            if (! hash_equals(self::policyRevision($current), $revision)) {
                // El aviso también presenta ambos valores cuando el recorrido histórico vuelve a Usuarios.
                $observed = array_map(fn (bool $on) => __('admin_nova.'.($on ? 'yes' : 'no')), $current);
                throw ValidationException::withMessages([
                    'revision' => __('admin_nova.policy_stale').' '.__('admin_nova.policy_current', $observed),
                ]);
            }

            $key = match ($policy) {
                'registration' => self::REGISTRATION,
                'approval' => self::POLICY,
            };
            $previous = $current[$policy];
            if ($previous === $enabled) {
                return;
            }

            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $enabled ? '1' : '0']);
            $this->audit->record($actor, $policy.'.policy', 'setting', null, ['from' => $previous, 'to' => $enabled]);
        }, 3);
    }

    /** Proyecta los controles. La mutación vuelve a verificar permisos y estados bajo bloqueo. */
    public function optionsFor(User $actor, User $target, array $abilities, int $activeSysOps): array
    {
        if (! $this->canManageTarget($actor, $target)) {
            return ['actions'=>[], 'ranks'=>[]];
        }

        $protected = $activeSysOps <= 1 && $target->rank === Rank::SysOp
            && $target->status === AccountStatus::Active && $target->hasVerifiedEmail();
        $rules = [
            'approve' => $target->status === AccountStatus::Approval && $target->hasVerifiedEmail(),
            'suspend' => ! $target->status->restricted() && ! $protected,
            'restore' => $target->status === AccountStatus::Suspended,
            'ban' => $target->status === AccountStatus::Suspended,
        ];
        $actions = array_keys(array_filter($rules, fn (bool $valid, string $action) =>
            $valid && in_array($this->requiredPermission($action), $abilities, true), ARRAY_FILTER_USE_BOTH));
        $ranks = ! $protected && $target->status !== AccountStatus::Banned && in_array('manage-ranks', $abilities, true)
            ? array_filter(Rank::cases(), fn (Rank $rank) => $rank !== $target->rank && $rank->level() <= $actor->rank->level())
            : [];

        return ['actions'=>$actions, 'ranks'=>$ranks];
    }

    private function canManageTarget(User $actor, User $target): bool
    {
        return ! $actor->is($target) && ($target->rank->level() < $actor->rank->level()
            || ($actor->rank === Rank::SysOp && $target->rank === Rank::SysOp));
    }

    private function requiredPermission(string $action): string
    {
        return match ($action) {
            'approve' => 'approve-users',
            'rank' => 'manage-ranks',
            default => 'suspend-users',
        };
    }

    /** Aplica la decisión solo si la cuenta mantiene la versión que se mostró al confirmar. */
    public function apply(User $actor, User $target, string $action, ?Rank $newRank, int $expectedVersion): void
    {
        DB::transaction(function () use ($actor, $target, $action, $newRank, $expectedVersion): void {
            $manual = $this->lockPolicy();
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $target = User::query()->lockForUpdate()->findOrFail($target->id);
            Gate::forUser($actor)->authorize($this->requiredPermission($action));
            abort_unless($this->canManageTarget($actor, $target), 403);
            // Compara la fila bloqueada antes de cambiar la cuenta, invalidar sesiones o registrar efectos.
            if ($target->auth_version !== $expectedVersion) {
                throw ValidationException::withMessages(['action' => __('admin_users.stale')]);
            }

            $previous = ['status' => $target->status->value, 'rank' => $target->rank->value];
            $newStatus = match ($action) {
                'approve' => $target->status === AccountStatus::Approval && $target->hasVerifiedEmail()
                    ? AccountStatus::Active : $this->invalid(),
                'suspend' => ! $target->status->restricted() ? AccountStatus::Suspended : $this->invalid(),
                'ban' => $target->status === AccountStatus::Suspended ? AccountStatus::Banned : $this->invalid(),
                'restore' => $target->status === AccountStatus::Suspended
                    ? $this->restoredStatus($target, $manual) : $this->invalid(),
                'rank' => $target->status === AccountStatus::Banned ? $this->invalid() : $target->status,
            };
            $rank = $action === 'rank' ? $newRank : $target->rank;
            abort_if($rank === null || ($action === 'rank' && $rank->level() > $actor->rank->level()), 403);

            if ($newStatus !== AccountStatus::Active || $rank !== Rank::SysOp) {
                $this->ensureSysOpSurvives($target);
            }
            $target->forceFill([
                'status' => $newStatus,
                'rank' => $rank,
                'auth_version' => $target->auth_version + 1,
                'remember_token' => null,
                'approved_at' => $action === 'approve' ? now() : $target->approved_at,
            ])->save();
            $this->audit->record($actor, 'user.'.$action, 'user', $target->id, [
                'from' => $previous,
                'to' => ['status' => $newStatus->value, 'rank' => $rank->value],
            ]);
            if ($action === 'approve') {
                DB::afterCommit(function () use ($target): void {
                    try {
                        $target->notify(new AccountApproved);
                    } catch (TransportExceptionInterface) {
                        Log::warning('Account approval notice could not be delivered', ['user_id' => $target->id]);
                    }
                });
            }
        }, 3);
    }

    /** Proyecta las concesiones almacenadas en un orden estable para el control de concurrencia. */
    public function permissionsByRank(): array
    {
        return DB::table('role_permissions')->orderBy('role_code')->orderBy('permission_code')->get()
            ->groupBy('role_code')->map(fn ($rows) => $rows->pluck('permission_code')->all())->all();
    }

    /** Identifica el estado editable que el operador vio antes de confirmar. */
    public function permissionRevision(array $grants): string
    {
        return hash('sha256', json_encode([
            $grants[Rank::Moderator->value] ?? [],
            $grants[Rank::Administrator->value] ?? [],
        ], JSON_THROW_ON_ERROR));
    }

    public function updateRankPermissions(User $actor, Rank $rank, array $permissions, string $revision): void
    {
        $this->persistRankPermissions($actor, [$rank->value => $permissions], $revision);
    }

    public function updatePermissionMatrix(User $actor, array $permissions, string $revision): void
    {
        $this->persistRankPermissions($actor, $permissions, $revision);
    }

    /** Guarda el conjunto completo en una transacción. Cada rango modificado emite un evento. */
    private function persistRankPermissions(User $actor, array $requested, string $revision): void
    {
        DB::transaction(function () use ($actor, $requested, $revision): void {
            $this->lockPolicy();
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manage-ranks');
            // El SysOp activo y verificado conserva su acceso: este guardado solo admite rangos inferiores configurables.
            abort_unless($actor->rank === Rank::SysOp, 403);
            $grants = $this->permissionsByRank();
            // La comparación sucede bajo el mismo bloqueo para el guardado de matriz y el de un solo rango.
            if ($this->permissionRevision($grants) !== $revision) {
                throw ValidationException::withMessages(['permissions' => __('admin_permissions.stale')]);
            }

            foreach ($requested as $code => $permissions) {
                $rank = Rank::tryFrom($code);
                abort_unless($rank?->canConfigurePermissions(), 403);
                abort_if(array_diff($permissions, $rank->permissions()), 403);

                if (! in_array('manage-users', $permissions, true)
                    && array_intersect(['suspend-users', 'approve-users', 'approval-policy'], $permissions)) {
                    throw ValidationException::withMessages(['permissions' => __('account.permissions_dependency')]);
                }
                $this->saveRankGrants($actor, $rank, $grants[$code] ?? [], $permissions);
            }
        }, 3);
    }

    /** Registra el antes y el después de la concesión que realmente cambió. */
    private function saveRankGrants(User $actor, Rank $rank, array $current, array $permissions): void
    {
        sort($permissions, SORT_STRING);
        $removed = array_diff($current, $permissions);
        $added = array_diff($permissions, $current);
        if (! $removed && ! $added) {
            return;
        }

        DB::table('role_permissions')->where('role_code', $rank->value)->whereIn('permission_code', $removed)->delete();
        foreach ($added as $permission) {
            DB::table('role_permissions')->insert(['role_code' => $rank->value, 'permission_code' => $permission]);
        }
        $this->audit->record($actor, 'rank.permissions.update', 'role', null, [
            'rank' => $rank->value, 'from' => $current, 'to' => $permissions,
        ]);
    }

    public function ensureSysOpSurvives(User $target): void
    {
        if ($target->rank === Rank::SysOp && $target->status === AccountStatus::Active
            && ! User::query()->where('rank', Rank::SysOp->value)->where('status', AccountStatus::Active->value)
                ->whereNotNull('email_verified_at')->whereKeyNot($target->id)->exists()) {
            throw ValidationException::withMessages(['action' => __('account.last_sysop')]);
        }
    }

    private function restoredStatus(User $target, bool $manual): AccountStatus
    {
        if (! $target->hasVerifiedEmail()) {
            return AccountStatus::Verification;
        }

        return $manual && ! $target->approved_at ? AccountStatus::Approval : AccountStatus::Active;
    }

    private function invalid(): never
    {
        throw ValidationException::withMessages(['action' => __('account.invalid_transition')]);
    }
}
