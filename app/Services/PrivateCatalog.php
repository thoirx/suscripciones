<?php

namespace App\Services;

use App\Models\CatalogLogo;
use App\Models\CatalogService;
use App\Support\InitialCatalogInventory;
use App\Support\InitialCatalogRights;
use RuntimeException;

final class PrivateCatalog
{
    private const ORIGINS = ['http://localhost:8095', 'http://127.0.0.1:8095'];
    private const FILE = 'app/private/localhost-8095/decision.json';

    private function local(): bool
    {
        return app()->environment('local') && in_array(config('app.url'), self::ORIGINS, true);
    }

    public function enabledHere(): bool
    {
        return $this->local() && in_array(request()->getSchemeAndHttpHost(), self::ORIGINS, true)
            && is_file(storage_path(self::FILE));
    }

    public function version(CatalogService $service): ?array
    {
        $row = $this->eligible($service);
        if (!$row) return null;
        $hidden = once(fn () => \Illuminate\Support\Facades\DB::table('settings')
            ->where('key', 'like', 'private-logo-%')->pluck('value', 'key'));

        return $hidden->get('private-logo-'.$row['id']) === $row['input'] ? null : $row;
    }

    public function eligible(CatalogService $service): ?array
    {
        if (!$this->enabledHere() || !$service->active || !$service->category?->active || $service->logo_approved_at) {
            return null;
        }
        $file = storage_path(self::FILE);
        if (!is_file($file)) return null;
        $batch = once(fn () => json_decode(file_get_contents($file), true));
        $row = $batch['versions'][$service->slug] ?? null;
        if (!$row || !$row['enabled'] || $row['service'] !== $service->id) return null;
        $version = $service->logoVersions()->latest('id')->first();
        if (!$version || $version->status !== 'pending' || $version->id !== $row['id']
            || $version->sha256 !== $row['output'] || ($version->provenance['input_sha256'] ?? null) !== $row['input']
            || $version->getRawOriginal('updated_at') !== $row['updated']) return null;
        $png = dirname($file).'/'.$row['input'].'.png';
        if (!is_file($png)) return null;
        $bytes = file_get_contents($png);

        return hash_equals($row['input'], hash('sha256', $bytes)) ? $row + ['bytes' => $bytes] : null;
    }

    public function apply(?string $package, ?string $disable, ?string $restore): int
    {
        if (!app()->runningInConsole() || !$this->local() || count(array_filter([$package,$disable,$restore])) !== 1) {
            throw new RuntimeException('Expected one local operation.');
        }
        $file = storage_path(self::FILE);
        $dir = dirname($file);
        if (!is_dir($dir)) mkdir($dir, 0750, true);
        if (!chgrp($dir, 'www-data')) throw new RuntimeException('Local group unavailable.');
        $lock = fopen($dir.'/lock', 'c');
        if (!$lock || !flock($lock, LOCK_EX)) throw new RuntimeException('Lock unavailable.');
        try {
            $batch = is_file($file) ? json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR)
                : ['versions'=>[], 'history'=>[]];
            $previous = $batch;
            if ($package) {
                $marks = app(InitialCatalogInventory::class)->read($package)['marks'];
                $services = CatalogService::available()->with('category','logoVersions')->get()->keyBy('slug');
                foreach ($marks as $slug => $mark) {
                    $s = $services->get($slug);
                    $v = $s?->logoVersions->sole();
                    $input = $mark['metadata']['provenance']['input_sha256'];
                    if (!$v || $s->name !== $mark['name'] || $s->category->slug !== $mark['category']
                        || $s->logo_approved_at || $v->status !== 'pending' || $v->sha256 !== $mark['sha256']
                        || $v->source !== $mark['metadata']['source'] || $v->terms !== $mark['metadata']['terms']
                        || $v->attribution !== $mark['metadata']['attribution'] || $v->provenance['input_sha256'] !== $input
                        || CatalogLogo::readImage($v->path, $v->sha256, 'quarantine') !== $mark['bytes']) {
                        throw new RuntimeException("Version conflict: $slug");
                    }
                    $row = ['service'=>$s->id, 'id'=>$v->id, 'input'=>$input, 'output'=>$v->sha256,
                        'updated'=>$v->getRawOriginal('updated_at'), 'credit'=>app(InitialCatalogRights::class)->decision($mark)['credit'] ?? null,
                        'enabled'=>$previous['versions'][$slug]['enabled'] ?? true];
                    if (isset($previous['versions'][$slug]) && $previous['versions'][$slug] !== $row) {
                        throw new RuntimeException("Decision conflict: $slug");
                    }
                    $batch['versions'][$slug] = $row;
                }
                foreach ($marks as $slug => $mark) {
                    $hash = $batch['versions'][$slug]['input'];
                    $path = $dir.'/'.$hash.'.png';
                    if (!is_file($path)) $this->write($path, file_get_contents($package.'/'.$mark['path']));
                    if (hash_file('sha256', $path) !== $hash) throw new RuntimeException('PNG conflict.');
                }
            } else {
                $slug = $disable ?? $restore;
                if (!isset($batch['versions'][$slug])) throw new RuntimeException('Unknown version.');
                $batch['versions'][$slug]['enabled'] = (bool) $restore;
            }
            if ($batch !== $previous) {
                $batch['history'][] = ['actor'=>'owner/FIX-0012', 'destination'=>'localhost:8095', 'at'=>now()->toIso8601String(),
                    'action'=>$package ? 'install' : ($disable ? 'disable' : 'restore'), 'slug'=>$disable ?? $restore];
                $this->write($file, json_encode($batch, JSON_THROW_ON_ERROR));
            }
            return count(array_filter(array_column($batch['versions'], 'enabled')));
        } finally {
            fclose($lock);
        }
    }

    private function write(string $path, string $bytes): void
    {
        $tmp = tempnam(dirname($path), 'stage');
        if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !chgrp($tmp, 'www-data')
            || !chmod($tmp, 0640) || !rename($tmp, $path)) throw new RuntimeException('Unable to install local file.');
    }
}
