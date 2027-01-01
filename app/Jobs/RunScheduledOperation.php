<?php

/* Nota de aprendizaje. El trabajo serializa solo su identificador y revalida el estado en la base antes de ejecutar. */

namespace App\Jobs;

use App\Services\ScheduledOperations;
use Illuminate\Contracts\Queue\ShouldQueue;
use Throwable;

/** La cola privada conserva solo la referencia a la ejecución aprobada. */
final class RunScheduledOperation implements ShouldQueue
{
    public int $tries = 1;

    public function __construct(public readonly int $runId) {}

    public function handle(ScheduledOperations $operations): void
    {
        $operations->run($this->runId);
    }

    public function failed(?Throwable $error): void
    {
        // El trabajador puede perderse tras iniciar una entrega. No se repite el mensaje ni se guarda la excepción aquí.
        app(ScheduledOperations::class)->interrupted($this->runId);
    }
}
