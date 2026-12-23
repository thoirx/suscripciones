<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CatalogCategory extends Model
{
    protected $fillable = ['slug', 'name_es', 'name_en', 'active', 'sort_order'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function expenseSuggestion(): HasOne
    {
        return $this->hasOne(ExpenseCategory::class, 'catalog_slug', 'slug')->whereNull('user_id');
    }

    public function ensureExpenseSuggestion(): void
    {
        ExpenseCategory::firstOrCreate(['catalog_slug' => $this->slug], [
            'name' => $this->name_es,
            'name_en' => $this->name_en,
        ]);
    }

    public function label(): string
    {
        return app()->getLocale() === 'en' ? $this->name_en : $this->name_es;
    }
}
