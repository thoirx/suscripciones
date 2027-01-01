<?php

/* Nota de aprendizaje. Agrupa resultados públicos del catálogo y datos filtrados por el titular de la sesión. */

namespace App\Http\Controllers;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AlertPreferences;
use Illuminate\Database\Eloquent\Collection as ModelCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Http\Response;

class WorkspaceSearchController extends Controller
{
    public function __invoke(Request $request, AlertPreferences $alerts): Response
    {
        $query = trim($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '');
        $needle = Str::lower(Str::transliterate($query));
        $matches = fn (string $title): bool => str_contains(Str::lower(Str::transliterate($title)), $needle);
        $quick = $request->ajax();
        $groups = [];
        if ($needle !== '' || $quick) {
            $user = $request->user();
            $groups = [
                'ui.subscriptions' => $this->matchingSubscriptions($user, $matches, $quick ? 6 : 12),
                'catalog.title' => \App\Support\CatalogOrder::apply(CatalogService::available(), popularFirst: false)->with('category')->get()
                    ->filter(fn ($row) => $matches($row->name) || $matches($row->slug) || $row->matchesAlias($needle))
                    ->take($quick ? 14 : 12)
                    ->map(fn ($row) => ['title' => $row->name, 'url' => route('subscriptions.create', ['service' => $row->slug]), 'service' => $row]),
                'catalog.category' => $needle === '' ? collect() : CatalogCategory::where('active', true)->orderBy('sort_order')->get()
                    ->filter(fn ($row) => $matches($row->label()))
                    ->map(fn ($row) => ['title' => $row->label(), 'url' => route('catalog.index', ['category' => $row->slug])])
                    ->concat(ExpenseCategory::visibleTo($user)->orderBy('name')->get()->filter(fn ($row) => $matches($row->label()))
                        ->map(fn ($row) => ['title' => $row->label(), 'url' => route('subscriptions.index', ['category' => $row->id])]))->take(12),
                'v2.pages' => $this->pages($matches, $alerts->available()),
            ];
        }

        // La búsqueda rápida prioriza páginas para navegar sin escribir. Conserva los mismos filtros.
        if ($quick) {
            $groups = [
                'v2.pages' => $groups['v2.pages']->take($needle === '' ? 5 : 12),
                'ui.subscriptions' => $groups['ui.subscriptions'],
                'catalog.title' => $groups['catalog.title'],
                'catalog.category' => $groups['catalog.category'],
            ];
        }

        $data = ['q' => $query, 'groups' => array_map(fn ($rows) => $rows->collect(), $groups)];

        return response()->view($quick ? 'search.fragment' : 'search.index', $data)
            ->header('Cache-Control', 'private, no-store');
    }

    /** Lee los datos de marca de todos los resultados visibles juntos, tras delimitar titular, orden y límite. */
    private function matchingSubscriptions(User $user, callable $matches, int $limit): Collection
    {
        $models = Subscription::ownedBy($user)->unarchived()->latest('id')->cursor()
            ->filter(fn (Subscription $row) => $matches($row->name) || ($row->plan && $matches($row->plan)))
            ->take($limit)->all();
        $visible = new ModelCollection($models);
        $visible->load('catalogService.category');

        return $visible->map(fn (Subscription $row) => ['service'=>$row->catalogService,
            'price'=>\App\Support\MoneyAmount::display($row->amount_minor,$row->currency),
            'title'=>$row->name, 'url'=>route('subscriptions.show', $row)]);
    }

    private function pages(callable $matches, bool $hasInbox): Collection
    {
        $pages = [
            'dashboard' => ['dashboard', ['ui.overview']],
            'subscriptions.index' => ['subscriptions', ['ui.subscriptions']],
            'calendar' => ['calendar', ['ui.calendar']],
            'catalog.index' => ['catalog', ['fintech.catalog']],
        ];

        if ($hasInbox) {
            $pages['inbox.index'] = ['bell', ['v2.inbox']];
        }

        foreach ([
            'admin.overview' => ['manage-users', 'shield', ['fintech.panel', 'ui.admin']],
            'admin.users.index' => ['manage-users', 'people', ['fintech.users', 'ui.admin_users', 'v2.users']],
            'admin.services.index' => ['manage-catalog', 'shapes', ['fintech.brands', 'ui.admin_catalog', 'v2.brands']],
            'admin.permissions.index' => ['manage-ranks', 'shield', ['v2.permissions']],
            'admin.audit.index' => ['view-audit', 'scroll-text', ['admin_audit.title']],
            'admin.monitor.index' => ['view-monitor', 'activity', ['admin_nova.monitor']],
            'admin.operations.index' => ['operate-jobs', 'workflow', ['operations.title']],
            'admin.settings.index' => ['manage-global-settings', 'settings-2', ['admin_settings.title']],
        ] as $route => [$ability, $icon, $labels]) {
            if (Gate::allows($ability)) {
                $pages[$route] = [$icon, $labels];
            }
        }

        $pages += [
            'profile.edit' => ['profile', ['v2.profile', 'ui.profile']],
            'subscriptions.create' => ['plus', ['subscriptions.create']],
            'catalog.credits' => ['panels-top-left', ['fintech.credits', 'catalog.credits']],
            'expense-categories.index' => ['layers-3', ['subscriptions.categories']],
            'home' => ['home', ['fintech.webhome']],
        ];
        if ($hasInbox) {
            $pages['inbox.settings'] = ['settings-2', ['alerts.preferences']];
        }

        $pages += [
            'analytics' => ['activity', ['budgets.analytics']],
            'profile.budgets' => ['wallet', ['budgets.settings']],
        ];

        $results = collect();
        foreach ($pages as $route => [$icon, $labels]) {
            if (collect($labels)->contains(fn (string $label) => $matches(__($label)))) {
                $results->push(['title' => __($labels[0]), 'url' => route($route), 'icon' => $icon]);
            }
        }

        return $results;
    }
}
