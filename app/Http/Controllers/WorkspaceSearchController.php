<?php

namespace App\Http\Controllers;

use App\Models\CatalogCategory;
use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Services\AlertPreferences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WorkspaceSearchController extends Controller
{
    public function __invoke(Request $request, AlertPreferences $alerts): View
    {
        $query = trim($request->validate(['q' => ['nullable', 'string', 'max:120']])['q'] ?? '');
        $needle = Str::lower(Str::transliterate($query));
        $matches = fn (string $title): bool => str_contains(Str::lower(Str::transliterate($title)), $needle);
        $groups = [];
        if ($needle !== '' || $request->ajax()) {
            $user = $request->user();
            $groups = [
                'ui.subscriptions' => Subscription::ownedBy($user)->where('status', '<>', 'archived')
                    ->latest('id')->cursor()->filter(fn ($row) => $matches($row->name) || ($row->plan && $matches($row->plan)))->take($request->ajax() ? 5 : 12)
                    ->map(fn ($row) => ['service'=>$row->catalogService, 'price'=>\App\Support\MoneyAmount::display($row->amount_minor,$row->currency), 'title' => $row->name, 'url' => route('subscriptions.show', $row)]),
                'catalog.title' => \App\Support\CatalogOrder::apply(CatalogService::available(), popularFirst: false)->with('category')->get()
                    ->filter(fn ($row) => $matches($row->name) || $matches($row->slug))->take($request->ajax() ? 8 : 12)
                    ->map(fn ($row) => ['title' => $row->name, 'url' => route('subscriptions.create', ['service' => $row->slug]), 'service' => $row]),
                'catalog.category' => CatalogCategory::where('active', true)->orderBy('sort_order')->get()
                    ->filter(fn ($row) => $matches($row->label()))
                    ->map(fn ($row) => ['title' => $row->label(), 'url' => route('catalog.index', ['category' => $row->slug])])
                    ->concat(ExpenseCategory::visibleTo($user)->orderBy('name')->get()->filter(fn ($row) => $matches($row->label()))
                        ->map(fn ($row) => ['title' => $row->label(), 'url' => route('subscriptions.index', ['category' => $row->id])]))->take(12),
                'v2.pages' => $this->pages($matches, $alerts->available()),
            ];
        }

        if ($request->ajax()) {
            $groups = [
                'ui.subscriptions' => $groups['ui.subscriptions'],
                'v2.pages' => $needle === '' ? $groups['v2.pages']->take(6) : $groups['v2.pages'],
                'catalog.title' => $groups['catalog.title'],
                'catalog.category' => $groups['catalog.category'],
            ];
        }

        return view('search.index', ['q' => $query, 'groups' => array_map(fn ($rows) => $rows->collect(), $groups)]);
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

        $results = collect();
        foreach ($pages as $route => [$icon, $labels]) {
            if (collect($labels)->contains(fn (string $label) => $matches(__($label)))) {
                $results->push(['title' => __($labels[0]), 'url' => route($route), 'icon' => $icon]);
            }
        }

        return $results;
    }
}
