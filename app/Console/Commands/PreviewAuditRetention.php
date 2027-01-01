<?php

namespace App\Console\Commands;

use App\Services\AccessAudit;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

/** Simula la selección temporal sin depurar el historial ni establecer un plazo automático. */
final class PreviewAuditRetention extends Command
{
    protected $signature = 'zanev:audit-retention-preview {--before= : Fecha de corte UTC, AAAA-MM-DD} {--limit=100 : Filas máximas de la muestra}';

    protected $description = 'Simula un lote de retención de auditoría en modo de solo lectura';

    public function handle(AccessAudit $audit): int
    {
        $validator = Validator::make($this->options(), [
            'before' => ['required', 'date_format:Y-m-d'],
            'limit' => ['required', 'integer', 'between:1,1000'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first());

            return self::INVALID;
        }

        $cutoff = CarbonImmutable::createFromFormat('!Y-m-d', $this->option('before'), 'UTC');
        $size = (int) $this->option('limit');
        $batch = $audit->retentionBatch($cutoff, $size)->pluck('created_at');

        $this->line(json_encode([
            'mode'=>'preview', 'before'=>$cutoff->toIso8601ZuluString(), 'limit'=>$size,
            'selected'=>$batch->count(), 'oldest_utc'=>$batch->first(), 'newest_utc'=>$batch->last(),
        ], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
