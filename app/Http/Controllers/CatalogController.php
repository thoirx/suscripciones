<?php

namespace App\Http\Controllers;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CatalogController extends Controller
{
    public function credits(): View
    {
        $credits = [];
        $services = CatalogService::available()->with('category', 'approvedLogo')
            ->orderBy('name')->get();
        foreach ($services as $service) {
            if (!$service->logo_approved_at) {
                $local = app(\App\Services\PrivateCatalog::class)->version($service);
                if ($local && $local['credit']) $credits[] = ['service'=>$service] + $local['credit'];
                continue;
            }
            $version = $service->approvedLogo;
            $publication = $version?->provenance['publication'] ?? [];
            $credit = $publication['credit'] ?? null;
            if ($credit && $version->sha256 === $service->logo_sha256
                && ($publication['output_sha256'] ?? $version->sha256) === $version->sha256
                && (! isset($publication['input_sha256']) || $publication['input_sha256'] === ($version->provenance['input_sha256'] ?? null))
                && $service->hasPublishedLogo()) {
                $credits[] = ['service' => $service] + $credit;
            }
        }

        return view('catalog.credits', compact('credits'));
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
        ]);
        $q = trim($filters['q'] ?? '');
        $category = $filters['category'] ?? '';
        $categories = CatalogCategory::query()->where('active', true)->orderBy('sort_order')->get();
        $services = \App\Support\CatalogOrder::apply(CatalogService::available())
            ->with('category')
            ->when($category !== '', fn (Builder $query) =>
                $query->whereHas('category', fn (Builder $query) => $query->where('slug', $category)))
            ->get();
        if ($q !== '') {
            $needle = \Illuminate\Support\Str::lower(\Illuminate\Support\Str::transliterate($q));
            $services = $services->filter(fn ($row) =>
                str_contains(\Illuminate\Support\Str::lower(\Illuminate\Support\Str::transliterate($row->name)), $needle));
        }

        return view('catalog.index', compact('categories', 'services', 'q', 'category'));
    }
}
