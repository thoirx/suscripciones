<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Persiste el límite mensual de una moneda en sus unidades menores. */
class Budget extends Model
{
    protected function casts(): array
    {
        return ['period' => 'immutable_date', 'amount_minor' => 'integer'];
    }

    public function scopeOwnedBy(Builder $query, User $owner): Builder
    {
        return $query->where('user_id', $owner->id);
    }
}
