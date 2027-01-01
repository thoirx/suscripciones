<?php

/* Nota de aprendizaje. Presenta servicios activos y créditos de las versiones realmente visibles. */

namespace App\Http\Controllers;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\Subscription;
use App\Services\CatalogLogos;
use App\Support\CatalogOrder;
use Collator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class CatalogController extends Controller
{
    private const LICENSES = [
        'inter' => 'zs-errors/inter-LICENSE.txt',
        'manrope' => 'zs-errors/manrope-LICENSE.txt',
        'lucide' => 'lucide-LICENSE.txt',
    ];

    public function credits(CatalogLogos $logos): Response
    {
        $sources = CatalogService::available()->with('category', 'approvedLogo')->orderBy('name')->get()
            ->map(function (CatalogService $service) use ($logos): ?array {
                $version = $logos->visibleAttribution($service);

                return $version ? ['service' => $service] + $version : null;
            })->filter()->values();
        $credits = $sources->filter(fn (array $source) => $source['credit'] !== null);

        return response()->view('catalog.credits', compact('credits', 'sources'))
            ->header('Cache-Control', 'private, no-store');
    }

    /** Sirve únicamente los avisos de licencia enumerados por nombre, sin rutas del solicitante. */
    public function license(string $name): BinaryFileResponse
    {
        abort_unless(isset(self::LICENSES[$name]), 404);

        return response()->file(resource_path('licenses/'.self::LICENSES[$name]), [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'category' => ['nullable', 'string', 'max:80'],
            'order' => ['nullable', 'in:popular,az'],
            'fresh' => ['nullable', 'boolean'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $q = trim($filters['q'] ?? '');
        $category = $filters['category'] ?? '';
        $order = $filters['order'] ?? 'popular';
        $fresh = $request->boolean('fresh');
        $categories = CatalogCategory::query()->where('active', true)->orderBy('sort_order')->orderBy('id')->get();

        // El indicador y el filtro de servicios propios parten del mismo conjunto privado del titular.
        $owned = Subscription::ownedBy($request->user())->whereIn('status', ['active', 'paused'])
            ->whereNotNull('catalog_service_id')->distinct()->pluck('catalog_service_id')->flip();
        $results = CatalogService::available()
            ->with('category')
            ->when($category !== '', fn (Builder $query) =>
                $query->whereHas('category', fn (Builder $query) => $query->where('slug', $category)))
            ->when($fresh, fn (Builder $query) => $query->whereNotIn('id', $owned->keys()))
            ->get();
        $needle = CatalogService::searchKey($q);
        if ($needle !== '') {
            $results = $results->filter(fn (CatalogService $row) =>
                str_contains(CatalogService::searchKey($row->name.' '.str_replace('-', ' ', $row->slug)), $needle)
                || $row->matchesAlias($needle));
        }
        $collator = new Collator(app()->getLocale());
        $collator->setStrength(Collator::PRIMARY);
        $collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        $ranks = $order === 'popular' ? array_flip(CatalogOrder::featuredInNova()) : [];
        $ordered = $results->sort(static fn (CatalogService $a, CatalogService $b): int =>
            (($ranks[$a->slug] ?? PHP_INT_MAX) <=> ($ranks[$b->slug] ?? PHP_INT_MAX))
            ?: $collator->compare($a->name, $b->name) ?: $a->id <=> $b->id);
        $total = $ordered->count();
        // Mostrar más amplía la misma secuencia en lotes de treinta. Acotar antes de multiplicar evita desbordar.
        $page = min((int) ($filters['page'] ?? 1), max(1, (int) ceil($total / 30)));
        $services = $ordered->take($page * 30);
        $next = $services->count() < $total ? route('catalog.index', array_filter([
            'q' => $q, 'category' => $category, 'order' => $order === 'popular' ? null : $order,
            'fresh' => $fresh ? 1 : null,
        ], fn ($value) => $value !== null && $value !== '') + ['page' => $page + 1]) : null;

        return view('catalog.index', compact('categories', 'services', 'q', 'category', 'order', 'fresh', 'owned', 'total', 'next', 'page'));
    }
}
