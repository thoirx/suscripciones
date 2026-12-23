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

    public function __construct(private AccessAudit $audit) {}

    public function lockPolicy(): bool
    {
        return DB::table('settings')->where('key', self::POLICY)->lockForUpdate()->sole()->value === '1';
    }

    public static function registrationOpen(): bool
    {
        return DB::table('settings')->where('key', 'registration_open')->value('value') !== '0';
    }

    public function setRegistration(User $actor, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $enabled): void {
            $this->lockPolicy();
            Gate::forUser($actor->fresh())->authorize('approval-policy');
            $previous = self::registrationOpen();
            DB::table('settings')->updateOrInsert(['key' => 'registration_open'], ['value' => $enabled ? '1' : '0']);
            $this->audit->record($actor, 'registration.policy', 'setting', null, ['from' => $previous, 'to' => $enabled]);
        }, 3);
    }

    public function updatePolicy(User $actor, bool $enabled): void
    {
        DB::transaction(function () use ($actor, $enabled): void {
            $previous = $this->lockPolicy();
            Gate::forUser($actor->fresh())->authorize('approval-policy');
            DB::table('settings')->where('key', self::POLICY)->update(['value' => $enabled ? '1' : '0']);
            $this->audit->record($actor, 'approval.policy', 'setting', null, ['from' => $previous, 'to' => $enabled]);
        }, 3);
    }

    public function apply(User $actor, User $target, string $action, ?Rank $newRank): void
    {
        DB::transaction(function () use ($actor, $target, $action, $newRank): void {
            $manual = $this->lockPolicy();
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            $target = User::query()->lockForUpdate()->findOrFail($target->id);
            $gate = Gate::forUser($actor);
            $gate->authorize(match ($action) {
                'approve' => 'approve-users',
                'rank' => 'manage-ranks',
                default => 'suspend-users',
            });
            $peerSysOp = $actor->rank === Rank::SysOp && $target->rank === Rank::SysOp;
            abort_if($actor->is($target) || ($target->rank->level() >= $actor->rank->level() && ! $peerSysOp), 403);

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

    public function updateRankPermissions(User $actor, Rank $rank, array $permissions): void
    {
        DB::transaction(function () use ($actor, $rank, $permissions): void {
            $this->lockPolicy();
            $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
            Gate::forUser($actor)->authorize('manage-ranks');
            abort_unless($actor->rank->level() > $rank->level() && $rank->canConfigurePermissions(), 403);
            abort_if(array_diff($permissions, $rank->permissions()), 403);

            if (! in_array('manage-users', $permissions, true)
                && array_intersect(['suspend-users', 'approve-users', 'approval-policy'], $permissions)) {
                throw ValidationException::withMessages(['permissions' => __('account.permissions_dependency')]);
            }

            $current = DB::table('role_permissions')->where('role_code', $rank->value)
                ->orderBy('permission_code')->pluck('permission_code')->all();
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
        }, 3);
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
