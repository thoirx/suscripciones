<?php

/* Nota de aprendizaje. Relaciona un servicio estable con su categoría, sus alias y sus versiones gráficas. */

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class CatalogService extends Model
{
    protected $fillable = ['catalog_category_id', 'slug', 'name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'logo_approved_at' => 'datetime', 'aliases' => 'array'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(CatalogCategory::class, 'catalog_category_id');
    }

    public function scopeAvailable(Builder $query): Builder
    {
        return $query->where('active', true)->whereHas('category', fn (Builder $category) => $category->where('active', true));
    }

    public function logoVersions(): HasMany
    {
        return $this->hasMany(CatalogLogo::class);
    }

    public function approvedLogo(): HasOne
    {
        return $this->hasOne(CatalogLogo::class)->where('status', 'approved');
    }

    public function initials(): string
    {
        return Str::upper(Str::substr($this->name, 0, 2));
    }

    public static function searchKey(string $label): string
    {
        return Str::lower(Str::transliterate($label));
    }

    /** Los alias conservan su grafía en el inventario. La búsqueda compara texto sin acentos ni mayúsculas. */
    public function matchesAlias(string $needle): bool
    {
        return collect($this->aliases)->contains(fn (string $alias): bool => str_contains(self::searchKey($alias), $needle));
    }

    public function hasPublishedLogo(): bool
    {
        return $this->publishedLogoBytes() !== null;
    }

    public function publishedLogoBytes(): ?string
    {
        if (!$this->logo_approved_at) {
            return app(\App\Services\PrivateCatalog::class)->version($this)['bytes'] ?? null;
        }

        return $this->active && $this->category?->active && $this->logo_approved_at !== null
            ? CatalogLogo::readImage($this->logo_path, $this->logo_sha256, 'approved')
            : null;
    }
}
