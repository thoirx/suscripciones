<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CatalogLogo extends Model
{
    public const RESTORABLE = ['withdrawn', 'superseded'];

    protected $fillable = [
        'catalog_service_id','path','sha256','source','terms','attribution','status',
        'provenance','submitted_by','decided_by','approval_reference','decided_at',
    ];

    protected function casts(): array
    {
        return ['decided_at'=>'datetime', 'provenance'=>'array'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(CatalogService::class, 'catalog_service_id');
    }

    public static function readImage(?string $path, ?string $sha, string $directory): ?string
    {
        if ($path === null || $sha === null || ! preg_match('#\Acatalog-logos/'.preg_quote($directory, '#').'/[0-9a-f-]{36}\.png\z#D', $path)) {
            return null;
        }
        $stream = Storage::disk('local')->readStream($path);
        if (! is_resource($stream)) {
            return null;
        }

        try {
            $bytes = stream_get_contents($stream, 262145);
        } finally {
            fclose($stream);
        }

        return is_string($bytes) && strlen($bytes) <= 262144 && hash_equals($sha, hash('sha256', $bytes)) ? $bytes : null;
    }
}
