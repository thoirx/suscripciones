<?php

/* Nota de aprendizaje. Serializa la admisión, ejecuta el lote previsto y conserva estados para auditoría y conciliación. */

namespace App\Services;

use App\Enums\Operation;
use App\Jobs\RunScheduledOperation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Throwable;

/** Reserva, ejecución y auditoría de la cola de operaciones con Límite común por ciclo. */
final class ScheduledOperations
{
    public const CONNECTION = 'operations';
    public const QUEUE = 'zanevspace-operations';
    public const SLOT_SECONDS = 300;
    public const BATCH_SIZE = 50;

    public function __construct(private SubscriptionAlerts $alerts, private AccessAudit $audit) {}

    public static function slot(int $timestamp): int
    {
        return $timestamp - $timestamp % self::SLOT_SECONDS;
    }

    /**
     * La fila del planificador serializa la admisión en la base compartida. La clave operación/tramo
     * conserva la idempotencia aunque el trabajo ya se haya consumido o el formulario llegue tarde.
     * La reserva, el trabajo y su auditoría se confirman juntos.
     */
    public function request(Operation $operation, int $slot, ?User $actor = null): string
    {
        if (! config('operations.enabled')) {
            return 'disabled';
        }

        return DB::transaction(function () use ($operation, $slot, $actor): string {
            DB::table('operation_scheduler')->where('id', 1)->update(['id'=>1]);
            if ($actor !== null) {
                $actor = User::query()->lockForUpdate()->findOrFail($actor->id);
                Gate::forUser($actor)->authorize('operate-jobs');
            }

            if (DB::table('operation_runs')->where(['operation'=>$operation->value, 'slot'=>$slot])->exists()) {
                return 'existing';
            }
            if ($slot !== self::slot(now()->timestamp)) {
                return 'stale';
            }
            if (DB::table('operation_runs')->whereIn('status', ['queued','running'])->exists()) {
                return 'busy';
            }
            if ($operation === Operation::RetryEmail && ! $this->alerts->retryableEmail()->exists()) {
                return 'empty';
            }

            $id = DB::table('operation_runs')->insertGetId([
                'operation'=>$operation->value, 'slot'=>$slot, 'source'=>$actor ? 'manual' : 'scheduler',
                'actor_id'=>$actor?->id, 'status'=>'queued', 'requested_at'=>now(),
            ]);
            Queue::connection(self::CONNECTION)->push(new RunScheduledOperation($id), '', self::QUEUE);
            $this->audit->record($actor, 'operations.requested', 'operation_run', $id, ['operation'=>$operation->value]);

            return 'queued';
        }, 3);
    }

    /** El latido acredita un tick CLI. La cadencia automática de avisos sigue gobernada por su ajuste previo. */
    public function tick(): void
    {
        $now = now();
        DB::table('operation_scheduler')->where('id', 1)
            ->where(fn ($query) => $query->whereNull('last_tick_at')->orWhere('last_tick_at', '<', $now))
            ->update(['last_tick_at'=>$now]);
        if (config('alerts.schedule')) {
            $this->request(Operation::Cycle, self::slot($now->timestamp));
        }
    }

    /** Un trabajo devuelto dos veces a Laravel solo puede adquirir una vez la ejecución reservada. */
    public function run(int $id): void
    {
        $claimed = DB::table('operation_runs')->where('id', $id)->where('status', 'queued')
            ->update(['status'=>'running', 'started_at'=>now()]);
        if ($claimed !== 1) {
            return;
        }

        $run = DB::table('operation_runs')->find($id);
        $actor = $run->actor_id === null ? null : User::find($run->actor_id);
        if (! config('operations.enabled') || ! ($run->source === 'scheduler' ? config('alerts.schedule') : $actor?->can('operate-jobs'))) {
            $this->finish($id, ['running'], 'cancelled', [], $actor);
            return;
        }

        try {
            $counts = match (Operation::from($run->operation)) {
                Operation::Cycle => ['created'=>$this->alerts->generate()] + $this->alerts->dispatch(self::BATCH_SIZE),
                Operation::RetryEmail => $this->alerts->retryEmail(self::BATCH_SIZE),
            };
        } catch (Throwable) {
            // Una interrupción puede ocurrir después del transporte. El despacho conserva sus reservas y no se repite aquí.
            $this->finish($id, ['running'], 'uncertain', [], $actor);
            return;
        }

        $this->finish($id, ['running'], 'completed', $counts, $actor);
    }

    public function interrupted(int $id): void
    {
        $run = DB::table('operation_runs')->find($id);
        $actor = $run?->actor_id === null ? null : User::find($run->actor_id);
        $this->finish($id, ['queued','running'], 'uncertain', [], $actor);
    }

    /** El historial y el resultado de auditoría cambian juntos. Nunca se serializa una excepción o un destino. */
    private function finish(int $id, array $was, string $status, array $counts, ?User $actor): void
    {
        DB::transaction(function () use ($id, $was, $status, $counts, $actor): void {
            $recorded = DB::table('operation_runs')->where('id', $id)->whereIn('status', $was)->update([
                'status'=>$status, 'finished_at'=>now(), 'counts'=>json_encode($counts, JSON_THROW_ON_ERROR),
            ]);
            if ($recorded === 1) {
                $result = match ($status) { 'completed'=>'ok', 'cancelled'=>'denied', default=>'failed' };
                $this->audit->record($actor, 'operations.finished', 'operation_run', $id,
                    ['status'=>$status, 'counts'=>$counts], $result);
            }
        });
    }
}
