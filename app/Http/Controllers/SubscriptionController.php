<?php

namespace App\Http\Controllers;

use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Services\Recurrence;
use App\Services\SubscriptionOverview;
use App\Support\MoneyAmount;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriptionController extends Controller
{
    public function index(Request $request, Recurrence $recurrence, SubscriptionOverview $overview): View
    {
        [$filter, $query] = $this->filtered($request);
        $today = $recurrence->todayFor($request->user()->timezone);
        $page = Paginator::resolveCurrentPage();
        $limit = 25;
        $ordered = $this->orderedIds($query, $recurrence, $today, $filter);
        $ids = array_slice($ordered, ($page - 1) * $limit, $limit + 1);
        $items = new Paginator(iterator_to_array($this->inOrder($query, $ids)), $limit, $page, ['path' => Paginator::resolveCurrentPath()]);
        $items->appends($filter);
        $renewalDates = $items->getCollection()->mapWithKeys(fn (Subscription $item) =>
            [$item->id => $recurrence->next($item, $today)]);
        $renewalReasons = $items->getCollection()->mapWithKeys(fn (Subscription $item) =>
            [$item->id => $renewalDates[$item->id] ? null : $recurrence->missingReason($item, $today)]);

        return view('subscriptions.index', [
            'matchingCount' => count($ordered),
            'renewalReasons' => $renewalReasons,
            'overviewGroups' => $overview->forUser($request->user(), $today, 2, $filter['currency'] ?? null)['groups'],
            'items' => $items, 'renewalDates' => $renewalDates,
            'categories' => ExpenseCategory::visibleTo($request->user())->orderBy('name')->get(),
            'currencies' => ProfileController::CURRENCIES,
            'filter' => $filter,
        ]);
    }

    public function export(Request $request, Recurrence $recurrence): StreamedResponse
    {
        [$filter, $query] = $this->filtered($request);
        $today = $recurrence->todayFor($request->user()->timezone);
        $items = $this->inOrder($query, $this->orderedIds($query, $recurrence, $today, $filter));

        return response()->streamDownload(function () use ($items, $today, $recurrence): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, [__('calendar.service'), __('v2.plan'), __('catalog.category'), __('subscriptions.table_amount'), __('account.currency'),
                __('calendar.renewal'), __('subscriptions.table_status')], ',', '"', '');
            foreach ($items as $item) {
                fputcsv($output, [
                    $this->csvText($item->name), $this->csvText($item->plan ?? ''), $this->csvText($item->expenseCategory->label()),
                    MoneyAmount::input($item->amount_minor, $item->currency), $item->currency,
                    $recurrence->next($item, $today)?->toDateString() ?? '', __('subscriptions.'.$item->status),
                ], ',', '"', '');
            }
            fclose($output);
        }, 'zanevspace-subscriptions.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function csvText(string $value): string
    {
        return preg_match('/\A(?:[\p{Z}\s\p{Cf}]*[=+@-]|[\p{Z}\p{Cf}]*[\t\r\n])/u', $value) ? "'".$value : $value;
    }

    private function inOrder(Builder $query, array $ordered): iterable
    {
        foreach (array_chunk($ordered, 200) as $ids) {
            $models = (clone $query)->whereKey($ids)->get()->keyBy('id');
            foreach ($ids as $id) {
                if ($item = $models->get($id)) yield $item;
            }
        }
    }

    private function filtered(Request $request): array
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'paused', 'cancelled', 'archived'])],
            'currency' => ['nullable', Rule::in(ProfileController::CURRENCIES)],
            'category' => ['nullable', 'integer'],
            'sort' => ['nullable', Rule::in(['name', 'renewal', 'recent', 'category', 'amount', 'status'])],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);
        $query = Subscription::ownedBy($request->user())->with('expenseCategory', 'catalogService.category')->withRenewalHistory();
        $q = trim($filter['q'] ?? '');
        if ($q !== '') {
            $search = str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($q));
            $query->where(function (Builder $matches) use ($search): void {
                $matches->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", ["%$search%"]);
                if (Schema::hasColumn('subscriptions','plan')) {
                    $matches->orWhereRaw("LOWER(plan) LIKE ? ESCAPE '!'", ["%$search%"]);
                }
            });
        }
        foreach (['status', 'currency', 'category'] as $key) {
            if (! empty($filter[$key])) {
                $query->where($key === 'category' ? 'expense_category_id' : $key, $filter[$key]);
            }
        }
        if (empty($filter['status'])) {
            $query->where('status', '<>', 'archived');
        }
        return [$filter, $query];
    }

    private function orderedIds(Builder $query, Recurrence $recurrence, CarbonImmutable $today, array $filter): array
    {
        $sort = $filter['sort'] ?? 'recent';
        $direction = ($filter['dir'] ?? 'asc') === 'desc' ? -1 : 1;
        if ($sort === 'recent') {
            return (clone $query)->orderByDesc('created_at')->orderByDesc('id')->pluck('id')->all();
        }
        $keys = [];
        foreach ((clone $query)->without('catalogService')->lazyById(200) as $item) {
            $keys[$item->id] = match ($sort) {
                'name' => mb_strtolower($item->name),
                'category' => mb_strtolower($item->expenseCategory->label()),
                'amount' => [$item->currency, $item->amount_minor],
                'status' => __('subscriptions.'.$item->status),
                'renewal' => $recurrence->next($item, $today)?->toDateString(),
            };
        }
        $ids = array_keys($keys);
        usort($ids, static function ($a, $b) use ($keys, $direction): int {
            // Missing renewals stay last in either direction.
            return (($keys[$a] === null) <=> ($keys[$b] === null))
                ?: $direction * ($keys[$a] <=> $keys[$b]) ?: $b <=> $a;
        });

        return $ids;
    }

    public function create(Request $request): View
    {
        $data = $request->validate(['service' => ['nullable', 'string', 'max:80']]);
        $service = isset($data['service']) ? CatalogService::available()->with('category.expenseSuggestion')->where('slug', $data['service'])->firstOrFail() : null;

        if ($request->old('from_picker') && $request->old('catalog_service_id')) {
            $service = CatalogService::available()->with('category.expenseSuggestion')->find((int) $request->old('catalog_service_id'));
        }

        return $this->form($request, new Subscription, $service);
    }

    public function store(Request $request, Recurrence $recurrence): RedirectResponse|JsonResponse
    {
        $values = $this->input($request);
        $item = $this->applySchedule(new Subscription(['status' => 'active']), $values, $request, $recurrence);
        if ($request->boolean('preview_renewal')) {
            return $this->preview($request, $item, $recurrence);
        }
        $item = DB::transaction(function () use ($request, $recurrence, $item): Subscription {
            $item->user_id = $request->user()->id;
            $this->save($item, $recurrence, $request, 'created');

            return $item;
        });

        return to_route('subscriptions.show', $item)->with('status', __('subscriptions.saved'));
    }

    public function show(Request $request, Subscription $subscription, Recurrence $recurrence): View
    {
        Gate::authorize('view', $subscription);

        $today = $recurrence->todayFor($request->user()->timezone);

        return view('subscriptions.show', [
            'summary' => $this->summary($subscription, $recurrence, $today),
            'canResume' => $recurrence->canResume($subscription, $today),
            'renewalReason' => $recurrence->missingReason($subscription, $today),
            'item' => $subscription->load('expenseCategory', 'catalogService.category'),
            'firstPaymentMade' => $this->firstPaymentMade($subscription),
            'today' => $recurrence->todayFor($request->user()->timezone)->toDateString(),
            'resumeSuggestion' => $subscription->status === 'paused'
                ? $recurrence->resumeSuggestion($subscription, $recurrence->todayFor($request->user()->timezone))
                : null,
            'nextRenewal' => $recurrence->next($subscription, $recurrence->todayFor($request->user()->timezone)),
        ]);
    }

    public function edit(Request $request, Subscription $subscription): View
    {
        Gate::authorize('update', $subscription);

        return $this->form($request, $subscription, $subscription->loadMissing('catalogService.category')->catalogService);
    }

    public function update(Request $request, Subscription $subscription, Recurrence $recurrence): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $subscription);
        $values = $this->input($request, $subscription);
        if ($request->boolean('preview_renewal')) {
            return $this->preview($request, $this->applySchedule(clone $subscription, $values, $request, $recurrence), $recurrence);
        }
        DB::transaction(function () use ($subscription, $values, $recurrence, $request): void {
            $item = Subscription::ownedBy($request->user())->lockForUpdate()->findOrFail($subscription->id);
            $this->applySchedule($item, $values, $request, $recurrence);
            $this->save($item, $recurrence, $request, 'edited');
        });

        return to_route('subscriptions.show', $subscription)->with('status', __('subscriptions.saved'));
    }

    public function change(Request $request, Subscription $subscription, Recurrence $recurrence): RedirectResponse
    {
        Gate::authorize('update', $subscription);
        $today = $recurrence->todayFor($request->user()->timezone);
        $data = $request->validate([
            'action' => ['required', Rule::in(['pause','resume','cancel','archive','restore'])],
            'resume_date' => ['nullable', 'prohibited_unless:action,resume', 'date_format:Y-m-d',
                'after_or_equal:'.$today->toDateString()],
        ]);
        DB::transaction(function () use ($request, $subscription, $recurrence, $today, $data): void {
            $item = Subscription::ownedBy($request->user())->lockForUpdate()->findOrFail($subscription->id);
            $status = match ($data['action']) {
                'pause' => $item->status === 'active' ? 'paused' : null,
                'resume' => $item->status === 'paused' ? 'active' : null,
                'cancel' => in_array($item->status, ['active','paused'], true) ? 'cancelled' : null,
                'archive' => $item->status !== 'archived' ? 'archived' : null,
                'restore' => $item->status === 'archived' ? $this->beforeArchive($item) : null,
            };
            if ($status === null) {
                throw ValidationException::withMessages(['action' => __('subscriptions.transition_invalid')]);
            }
            $schedule = $item->renewalSchedule();
            if ($data['action'] === 'resume') {
                if (! $recurrence->canResume($item, $today)) {
                    throw ValidationException::withMessages(['resume_date' => __('subscriptions.resume_unavailable')]);
                }
                $date = $data['resume_date'] ?? null;
                if (($item->auto_renew && (! $date || $date < $item->anchor_date->toDateString()
                    || ($item->end_date && $date >= $item->end_date->toDateString())
                    || $date === $schedule['paid_anchor'])) || (! $item->auto_renew && $date)) {
                    throw ValidationException::withMessages(['resume_date' => __('subscriptions.resume_outside')]);
                }
                $schedule['resumed_on'] = $today->toDateString();
                $schedule['legacy_date'] = null;
                $schedule['override'] = null;
                $item->setRenewalSchedule($schedule);
                $item->resume_date = $date;
            }

            $stateDate = $item->status === 'active' || ! $item->state_date ? $today : $item->state_date;
            $item->fill(['status' => $status, 'state_date' => $status === 'active' ? null : $stateDate]);
            $this->save($item, $recurrence, $request, $data['action']);
        });

        return to_route('subscriptions.show', $subscription)->with('status', __('subscriptions.saved'));
    }

    private function beforeArchive(Subscription $item): string
    {
        $snapshot = DB::table('subscription_history')
            ->where('subscription_id', $item->id)
            ->where('event_type', 'archive')->latest('id')->value('snapshot');
        $previous = json_decode($snapshot ?? '{}', true)['previous_status'] ?? null;

        return in_array($previous, ['active', 'paused', 'cancelled'], true) ? $previous : 'paused';
    }

    public function destroy(Request $request, Subscription $subscription): RedirectResponse
    {
        Gate::authorize('delete', $subscription);
        $request->validate(['confirm' => ['required', 'accepted']]);
        Subscription::ownedBy($request->user())->whereKey($subscription->id)->delete();

        return to_route('subscriptions.index')->with('status', __('subscriptions.deleted'));
    }

    private function form(Request $request, Subscription $item, ?CatalogService $service): View
    {
        $recurrence = app(Recurrence::class);
        $today = $recurrence->todayFor($request->user()->timezone);

        return view('subscriptions.form', [
            'summary' => session('subscription_summary') ?? ($item->exists ? $this->summary($item, $recurrence, $today) : []),
            'item' => $item, 'service' => $service,
            'picker' => $item->exists ? [] : \App\Support\CatalogOrder::apply(CatalogService::available(), popularFirst: false)->with('category.expenseSuggestion')->get(),
            'canSetPlan' => Schema::hasColumn('subscriptions', 'plan'),
            'schedule' => $item->renewalSchedule(),
            'renewalReason' => $item->exists
                ? app(Recurrence::class)->missingReason($item, CarbonImmutable::today($request->user()->timezone))
                : 'no_renewal',
            'firstPaymentMade' => $item->exists ? $this->firstPaymentMade($item) : null,
            'selectedCategory' => $item->exists ? $item->expense_category_id : $service?->category?->expenseSuggestion?->id,
            'categories' => ExpenseCategory::visibleTo($request->user())->orderBy('name')->get(),
            'currencies' => ProfileController::CURRENCIES, 'units' => Recurrence::UNITS,
            'today' => CarbonImmutable::today($request->user()->timezone)->toDateString(),
        ]);
    }

    private function input(Request $request, ?Subscription $existing = null): array
    {
        $owner = $request->user()->id;
        $canSetPlan = Schema::hasColumn('subscriptions', 'plan');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'plan' => ['nullable', Rule::when(! $canSetPlan, 'prohibited'), 'string', 'max:120'],
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories','id')->where(
                fn ($query) => $query->where(fn ($group) => $group->whereNull('user_id')->orWhere('user_id',$owner))
            )],
            'catalog_service_id' => ['nullable', 'integer'],
            'amount' => ['required', 'string', 'max:14'],
            'currency' => ['required', Rule::in(ProfileController::CURRENCIES)],
            'start_date' => ['required', 'date_format:Y-m-d', 'after:1900-01-01', 'before:2150-01-01'],
            'anchor_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:2150-01-01'],
            'trial_end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before_or_equal:anchor_date'],
            'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date', Rule::when($request->filled('trial_end_date'), 'after_or_equal:trial_end_date'), 'before:2150-01-01'],
            'frequency_unit' => ['required', Rule::in(Recurrence::UNITS)],
            'frequency_interval' => ['required', 'integer', 'min:1', 'max:100'],
            'auto_renew' => ['required', 'boolean'],
            'first_payment_made' => [$existing ? 'prohibited' : 'nullable', 'boolean'],
            'renewal_override' => ['nullable', 'date_format:Y-m-d', 'before:2150-01-01'],
            'renewal_choice' => ['nullable', Rule::in(['keep', 'clear'])],
            'preview_renewal' => ['nullable', 'boolean'],
            'payment_label' => ['nullable', 'string', 'max:120'],
            'url' => ['nullable', 'url:http,https', 'max:500'],
            'notes' => ['nullable', 'string', 'max:8000'],
        ]);

        if (! empty($data['catalog_service_id']) && (int) $data['catalog_service_id'] !== $existing?->catalog_service_id
            && ! CatalogService::available()->whereKey($data['catalog_service_id'])->exists()) {
            throw ValidationException::withMessages(['catalog_service_id' => __('subscriptions.service_unavailable')]);
        }
        $data['amount_minor'] = MoneyAmount::fromInput($data['amount'], $data['currency']);
        if (! $canSetPlan) unset($data['plan']);

        return $data;
    }

    private function applySchedule(Subscription $item, array $data, Request $request, Recurrence $recurrence): Subscription
    {
        $schedule = $item->renewalSchedule();
        $today = $recurrence->todayFor($request->user()->timezone)->toDateString();
        $item->fill(Arr::except($data, ['amount', 'first_payment_made', 'renewal_override', 'renewal_choice', 'preview_renewal']));
        $anchor = $item->anchor_date->toDateString();
        $timelineChanged = $item->isDirty(['anchor_date', 'frequency_unit', 'frequency_interval', 'end_date']);
        $entered = $data['renewal_override'] ?? null;
        $choice = $data['renewal_choice'] ?? null;

        if (! $item->exists && array_key_exists('first_payment_made', $data)) {
            $schedule['first_payment_made'] = (bool) $data['first_payment_made'];
            $schedule['paid_anchor'] = $schedule['first_payment_made'] ? $anchor : null;
            if ($schedule['paid_anchor'] && $anchor > $today) {
                throw ValidationException::withMessages(['first_payment_made' => __('subscriptions.paid_future')]);
            }
        }
        if ($timelineChanged && $schedule['legacy_date'] && ! $entered && ! $choice) {
            throw ValidationException::withMessages(['renewal_choice' => __('subscriptions.legacy_date_choice')]);
        }

        $legacy = $schedule['legacy_date'];
        if ($choice === 'clear' || $entered || ($choice === 'keep' && $legacy)) {
            $schedule['legacy_date'] = null;
            $schedule['override'] = $entered ?? ($choice === 'keep' ? $legacy : null);
            if ($legacy || $choice === 'clear') {
                $item->resume_date = null;
            }
        }
        $exception = $schedule['override'] ?? ($schedule['resumed_on'] ? $item->resume_date?->toDateString() : null);
        if ($exception && ($entered || $timelineChanged || ($choice === 'keep' && $legacy))
            && ($exception < $anchor || ($entered && $exception < $today)
                || ($schedule['resumed_on'] && $exception < $schedule['resumed_on'])
                || $exception === $schedule['paid_anchor']
                || ($item->end_date && $exception >= $item->end_date->toDateString()))) {
            throw ValidationException::withMessages(['renewal_override' => __('subscriptions.incompatible_exception')]);
        }

        $item->setRenewalSchedule($schedule);

        return $item;
    }

    private function preview(Request $request, Subscription $item, Recurrence $recurrence): RedirectResponse|JsonResponse
    {
        $summary = $this->summary($item, $recurrence, $recurrence->todayFor($request->user()->timezone));
        if ($request->expectsJson()) {
            return response()->json($summary)->header('Cache-Control', 'no-store');
        }

        $route = $item->exists
            ? to_route('subscriptions.edit', $item)
            : to_route('subscriptions.create', array_filter(['service' => $item->catalogService?->slug]));

        return $route->withInput($request->except(['_token', 'preview_renewal']))
            ->with('subscription_summary', $summary);
    }

    private function summary(Subscription $item, Recurrence $recurrence, CarbonImmutable $today): array
    {
        $annual = $recurrence->annualEquivalent($item);
        $next = $recurrence->next($item, $today);
        $local = fn (?CarbonImmutable $date) => $date?->locale(app()->getLocale())->isoFormat('LL');
        $money = fn ($minor) => MoneyAmount::display($minor->toScale(0, RoundingMode::HalfUp)->toInt(), $item->currency);

        return [
            'name' => $item->name,
            'price' => MoneyAmount::display($item->amount_minor, $item->currency),
            'monthly' => $money($annual->dividedBy(12)),
            'annual' => $money($annual),
            'next' => $local($next) ?? __('subscriptions.'.$recurrence->missingReason($item, $today)),
            'trial' => $local($item->trial_end_date),
            'end' => $local($item->end_date),
        ];
    }

    private function firstPaymentMade(Subscription $item): ?bool
    {
        return $item->renewalSchedule()['first_payment_made'];
    }

    private function save(Subscription $item, Recurrence $recurrence, Request $request, string $event): void
    {
        $before = $event === 'archive' ? ['previous_status' => $item->getRawOriginal('status')] : [];
        $item->next_renewal_date = $recurrence->next($item, $recurrence->todayFor($request->user()->timezone));
        $item->save();
        DB::table('subscription_history')->insert([
            'subscription_id' => $item->id, 'event_type' => $event,
            'effective_date' => $recurrence->todayFor($request->user()->timezone)->toDateString(),
            'snapshot' => json_encode($item->only([
                'amount_minor','currency','status','frequency_unit','frequency_interval','anchor_date','next_renewal_date',
                'trial_end_date','end_date','resume_date','state_date','auto_renew',
            ]) + $before + ['renewal_schedule' => $item->renewalSchedule()], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }
}
