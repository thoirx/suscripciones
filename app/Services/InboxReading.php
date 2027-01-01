<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Cambia solo read_at de entregas web, con un punto de deshacer de la última operación real. */
final class InboxReading
{
    private const AUDIT_ACTION = 'inbox.read-state';

    public function __construct(private AccessAudit $audit) {}

    /** Un identificador ajeno o de otro canal no produce una operación. La repetición conserva la fecha. */
    public function update(User $owner, int $delivery, bool $read): ?array
    {
        return DB::transaction(function () use ($owner, $delivery, $read): ?array {
            $this->lockOwner($owner);
            $row = $this->deliveries($owner)->where('id', $delivery)->first(['id', 'read_at']);
            abort_if($row === null, 404);
            if (($row->read_at !== null) === $read) {
                return null;
            }

            $this->deliveries($owner)->where('id', $delivery)->update(['read_at' => $read ? now() : null]);

            return $this->receipt($owner, [$delivery], $row->read_at, false);
        }, 3);
    }

    /** Selecciona solo las filas que cambian. Las lecturas anteriores quedan fuera del deshacer. */
    public function readAll(User $owner): ?array
    {
        return DB::transaction(function () use ($owner): ?array {
            $this->lockOwner($owner);
            $unread = $this->deliveries($owner)->whereNull('read_at');
            $ids = (clone $unread)->pluck('id')->all();
            if ($ids === []) {
                return null;
            }

            $unread->whereIntegerInRaw('id', $ids)->update(['read_at' => now()]);

            return $this->receipt($owner, $ids, null, true);
        }, 3);
    }

    /** Rechaza una operación obsoleta, incluida una escritura posterior desde otro navegador. */
    public function undo(User $owner, array $receipt): bool
    {
        return DB::transaction(function () use ($owner, $receipt): bool {
            $this->lockOwner($owner);
            $latest = DB::table('audit_logs')->where('actor_id', $owner->id)->where('action', self::AUDIT_ACTION)->max('id');
            if ((int) $latest !== $receipt['revision']) {
                return false;
            }

            $this->deliveries($owner)->whereIntegerInRaw('id', $receipt['ids'])->update(['read_at' => $receipt['before']]);
            $this->audit->record($owner, self::AUDIT_ACTION, 'user', $owner->id);

            return true;
        }, 3);
    }

    private function deliveries(User $owner): Builder
    {
        return DB::table('alert_deliveries')->where(['channel' => 'web', 'status' => 'sent'])
            ->whereIn('subscription_alert_id', DB::table('subscription_alerts')->where('user_id', $owner->id)->select('id'));
    }

    /** El bloqueo común serializa las mutaciones incluso cuando las sesiones son distintas. */
    private function lockOwner(User $owner): void
    {
        $current = User::query()->lockForUpdate()->findOrFail($owner->id);
        abort_unless($current->status === $owner->status && $current->auth_version === $owner->auth_version, 403);
    }

    private function receipt(User $owner, array $ids, ?string $before, bool $bulk): array
    {
        // La auditoría conserva el orden de las operaciones, sin texto ni identificadores de avisos.
        $revision = $this->audit->record($owner, self::AUDIT_ACTION, 'user', $owner->id);

        return ['revision' => $revision, 'ids' => $ids, 'before' => $before, 'bulk' => $bulk];
    }
}
