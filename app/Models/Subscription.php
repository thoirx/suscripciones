<?php
/* Nota de aprendizaje.
 * Conecta las columnas de calendario, importes y relaciones con objetos PHP. Los
 * ámbitos de consulta y el historial de renovación centralizan las reglas de lectura.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class Subscription extends Model
{
    private ?array $workingSchedule = null;

    protected $fillable = [
        'expense_category_id', 'catalog_service_id', 'name', 'plan', 'amount_minor', 'currency',
        'start_date', 'anchor_date', 'next_renewal_date', 'trial_end_date', 'end_date', 'resume_date',
        'state_date', 'frequency_unit', 'frequency_interval', 'status', 'auto_renew', 'payment_label', 'url', 'notes',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer', 'frequency_interval' => 'integer', 'auto_renew' => 'boolean',
            'start_date' => 'immutable_date', 'anchor_date' => 'immutable_date',
            'next_renewal_date' => 'immutable_date', 'trial_end_date' => 'immutable_date',
            'end_date' => 'immutable_date', 'resume_date' => 'immutable_date', 'state_date' => 'immutable_date',
        ];
    }

    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /** Excluye el archivo de la navegación y búsquedas ordinarias del titular. */
    public function scopeUnarchived(Builder $query): Builder
    {
        return $query->where('status', '<>', 'archived');
    }

    public function scopeWithRenewalHistory(Builder $query): Builder
    {
        return $query->addSelect([
            'latest_history' => DB::table('subscription_history')->select('snapshot')
                ->whereColumn('subscription_id', 'subscriptions.id')->latest('id')->limit(1),
            'created_history' => DB::table('subscription_history')->select('snapshot')
                ->whereColumn('subscription_id', 'subscriptions.id')->where('event_type', 'created')->orderBy('id')->limit(1),
        ]);
    }

    public function renewalSchedule(): array
    {
        if ($this->workingSchedule !== null) {
            return $this->workingSchedule;
        }

        if ($this->exists && ! array_key_exists('latest_history', $this->getAttributes())) {
            $history = static::query()->select('id')->withRenewalHistory()->findOrFail($this->id);
            $latest = $history->latest_history;
            $created = $history->created_history;
        } else {
            $latest = $this->latest_history;
            $created = $this->created_history;
        }

        $snapshot = json_decode($latest ?? '{}', true);
        $initial = json_decode($created ?? '{}', true);

        return $this->workingSchedule = $snapshot['renewal_schedule'] ?? [
            'first_payment_made' => $initial['first_payment_made'] ?? null,
            'paid_anchor' => ($initial['first_payment_made'] ?? false)
                ? substr($initial['anchor_date'] ?? $this->anchor_date?->toDateString() ?? '', 0, 10)
                : null,
            'override' => null,
            'resumed_on' => null,
            'legacy_date' => $this->resume_date?->toDateString(),
        ];
    }

    public function setRenewalSchedule(array $schedule): void
    {
        $this->workingSchedule = $schedule;
    }

    public function expenseCategory(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class);
    }

    public function catalogService(): BelongsTo
    {
        return $this->belongsTo(CatalogService::class);
    }
}
