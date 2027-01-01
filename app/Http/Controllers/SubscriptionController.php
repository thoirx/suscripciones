<?php
/* Nota de aprendizaje.
 * Coordina CRUD, estados, exportación y vista previa de suscripciones. Normaliza
 * dinero y fechas, valida el alcance y conserva historial para interpretar futuras
 * renovaciones.
 */

namespace App\Http\Controllers;

use App\Models\CatalogService;
use App\Models\ExpenseCategory;
use App\Models\Subscription;
use App\Services\Recurrence;
use App\Support\Csv;
use App\Support\MoneyAmount;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Collator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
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
    private const CYCLES = ['weekly'=>['week', 1], 'monthly'=>['month', 1], 'quarterly'=>['month', 3], 'yearly'=>['year', 1]];

    /* Nota de aprendizaje.
     * La página solo necesita las filas visibles, sus fechas y los totales de navegación.
     * Las previsiones completas pertenecen al Resumen.
     */
    public function index(Request $request, Recurrence $recurrence): View
    {
        [$filter, $query] = $this->filtered($request);
        $today = $recurrence->todayFor($request->user()->timezone);
        $limit = 8;
        $page = (int) ($filter['page'] ?? 1);
        $inMonth = [];
        if ($this->canPageByRecency($filter)) {
            // El orden reciente vive en SQL. Acotar la página conserva el último lote al pedir un índice mayor.
            $total = (clone $query)->count();
            $page = min($page, max(1, (int) ceil($total / $limit)));
            $direction = $filter['dir'] ?? 'desc';
            $rows = $total === 0 ? [] : (clone $query)->orderBy('created_at', $direction)->orderBy('id', $direction)
                ->forPage($page, $limit)->get();
        } else {
            // El resto necesita la misma colación y fechas efectivas que usa el CSV.
            [$ordered, $inMonth] = $this->orderedIds($query, $recurrence, $today, $filter);
            $total = count($ordered);
            $page = min($page, max(1, (int) ceil($total / $limit)));
            $ids = array_slice($ordered, ($page - 1) * $limit, $limit);
            $rows = iterator_to_array($this->inOrder($query, $ids));
        }
        unset($filter['page']);
        $items = new LengthAwarePaginator($rows, $total, $limit, $page,
            ['path' => LengthAwarePaginator::resolveCurrentPath()]);
        $items->appends($filter);
        $renewalDates = $items->getCollection()->mapWithKeys(fn (Subscription $item) =>
            [$item->id => $inMonth[$item->id] ?? $recurrence->next($item, $today)]);
        $renewalReasons = $items->getCollection()->mapWithKeys(fn (Subscription $item) =>
            [$item->id => $renewalDates[$item->id] ? null : $recurrence->missingReason($item, $today)]);
        $equivalents = $items->getCollection()->mapWithKeys(function (Subscription $item) use ($recurrence): array {
            $annual = $recurrence->annualEquivalent($item);

            return [$item->id => [
                MoneyAmount::display($annual->dividedBy(12)->toScale(0, RoundingMode::HalfUp)->toInt(), $item->currency),
                MoneyAmount::display($annual->toScale(0, RoundingMode::HalfUp)->toInt(), $item->currency),
            ]];
        });
        $owned = Subscription::ownedBy($request->user());
        $counts = (clone $owned)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return view('subscriptions.index', [
            'renewalReasons' => $renewalReasons, 'counts' => $counts, 'equivalents' => $equivalents, 'today' => $today,
            'items' => $items, 'renewalDates' => $renewalDates,
            'categories' => ExpenseCategory::visibleTo($request->user())->orderBy('name')->get(),
            'currencies' => $owned->distinct()->orderBy('currency')->pluck('currency'),
            'cycles' => array_keys(self::CYCLES),
            'filter' => $filter,
        ]);
    }

    /* Nota de aprendizaje.
     * Emite una respuesta CSV incremental usando la misma consulta del titular que el
     * listado.
     */
    public function export(Request $request, Recurrence $recurrence): StreamedResponse
    {
        [$filter, $query] = $this->filtered($request);
        $today = $recurrence->todayFor($request->user()->timezone);
        [$ordered, $inMonth] = $this->orderedIds($query, $recurrence, $today, $filter);
        $items = $this->inOrder($query, $ordered);

        return response()->streamDownload(function () use ($items, $today, $recurrence, $inMonth): void {
            $output = fopen('php://output', 'wb');
            fputcsv($output, [__('calendar.service'), __('v2.plan'), __('catalog.category'), __('subscriptions.table_amount'), __('account.currency'),
                __('calendar.renewal'), __('subscriptions.table_status')], ',', '"', '');
            foreach ($items as $item) {
                fputcsv($output, [
                    Csv::spreadsheetText($item->name), Csv::spreadsheetText($item->plan ?? ''), Csv::spreadsheetText($item->expenseCategory->label()),
                    MoneyAmount::input($item->amount_minor, $item->currency), $item->currency,
                    ($inMonth[$item->id] ?? $recurrence->next($item, $today))?->toDateString() ?? '', __('subscriptions.'.$item->status),
                ], ',', '"', '');
            }
            fclose($output);
        }, 'zanevspace-subscriptions.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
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

    /* Nota de aprendizaje.
     * Prepara los filtros de lectura y el conjunto base del titular para reutilizarlos en
     * listado y exportación.
     */
    private function filtered(Request $request): array
    {
        $filter = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'paused', 'cancelled', 'archived'])],
            'currency' => ['nullable', Rule::in(ProfileController::CURRENCIES)],
            'category' => ['nullable', 'integer'],
            'sort' => ['nullable', Rule::in(['name', 'renewal', 'recent', 'category', 'amount', 'status'])],
            'dir' => ['nullable', Rule::in(['asc', 'desc'])],
            'cycle' => ['nullable', Rule::in(array_keys(self::CYCLES))],
            'month' => ['nullable', 'regex:/\A20\d{2}-(0[1-9]|1[0-2])\z/'],
            'view' => ['nullable', Rule::in(['list', 'grid'])],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $filter = array_filter($filter, static fn ($value) => $value !== null && $value !== '');
        $query = Subscription::ownedBy($request->user())->with('expenseCategory', 'catalogService.category')->withRenewalHistory();
        if (isset($filter['cycle'])) {
            [$unit, $interval] = self::CYCLES[$filter['cycle']];
            $query->where('frequency_unit', $unit)->where('frequency_interval', $interval);
        }
        foreach (['status', 'currency', 'category'] as $key) {
            if (! empty($filter[$key])) {
                $query->where($key === 'category' ? 'expense_category_id' : $key, $filter[$key]);
            }
        }
        if (empty($filter['status'])) {
            $query->unarchived();
        }
        return [$filter, $query];
    }

    /** La búsqueda normalizada y un mes de cobro requieren calcular primero el conjunto elegible. */
    private function canPageByRecency(array $filter): bool
    {
        return ($filter['sort'] ?? 'recent') === 'recent' && ! isset($filter['month'])
            && CatalogService::searchKey(trim($filter['q'] ?? '')) === '';
    }

    /** Devuelve ID ordenados y, para un mes acotado, el primer cobro que se muestra y se exporta. */
    private function orderedIds(Builder $query, Recurrence $recurrence, CarbonImmutable $today, array $filter): array
    {
        $sort = $filter['sort'] ?? 'recent';
        $dir = $filter['dir'] ?? ($sort === 'recent' ? 'desc' : 'asc');
        $direction = $dir === 'desc' ? -1 : 1;
        if ($this->canPageByRecency($filter)) {
            return [(clone $query)->orderBy('created_at', $dir)->orderBy('id', $dir)->pluck('id')->all(), []];
        }
        $needle = CatalogService::searchKey(trim($filter['q'] ?? ''));
        $month = isset($filter['month']) ? CarbonImmutable::parse($filter['month'].'-01', $today->timezone) : null;
        $keys = [];
        $names = [];
        $dates = [];
        $collator = new Collator(app()->getLocale());
        $collator->setStrength(Collator::PRIMARY);
        $collator->setAttribute(Collator::NUMERIC_COLLATION, Collator::ON);
        foreach ((clone $query)->without('catalogService')->lazyById(200) as $item) {
            $category = $item->expenseCategory->label();
            if ($needle !== '' && ! str_contains(CatalogService::searchKey($item->name.' '.$item->plan.' '.$category), $needle)) {
                continue;
            }
            if ($month !== null) {
                $dates[$item->id] = $recurrence->dates($item, $month, $month->endOfMonth())->current();
                if ($dates[$item->id] === null) {
                    unset($dates[$item->id]);
                    continue;
                }
            }
            $names[$item->id] = $item->name;
            $keys[$item->id] = match ($sort) {
                'name' => $item->name,
                'category' => $category,
                'amount' => [$item->currency, $item->amount_minor],
                'status' => __('subscriptions.'.$item->status),
                'renewal' => ($dates[$item->id] ?? $recurrence->next($item, $today))?->toDateString(),
                'recent' => $item->created_at?->getTimestamp() ?? 0,
            };
        }
        $ids = array_keys($keys);
        usort($ids, static function ($a, $b) use ($keys, $names, $direction, $sort, $collator): int {
            // Una fecha ausente sigue al final. Para importes se ordena primero por moneda y luego por céntimos.
            $left = $keys[$a];
            $right = $keys[$b];
            $order = in_array($sort, ['name','category','status'], true)
                ? (int) $collator->compare($left, $right) : $left <=> $right;

            $tieBreaker = $sort === 'recent'
                ? $direction * ($a <=> $b)
                : ((int) $collator->compare($names[$a], $names[$b]) ?: $b <=> $a);

            return (($left === null) <=> ($right === null)) ?: $direction * $order ?: $tieBreaker;
        });

        return [$ids, $dates];
    }

    public function create(Request $request): View
    {
        $data = $request->validate(['service' => ['nullable', 'string', 'max:80']]);
        $service = isset($data['service']) ? CatalogService::available()->with('category.expenseSuggestion')->where('slug', $data['service'])->firstOrFail() : null;

        return $this->form($request, new Subscription, $service);
    }

    /* Nota de aprendizaje.
     * Valida datos, crea un modelo del titular y calcula la programación. Una vista previa
     * utiliza el cálculo antes de decidir si corresponde guardar.
     */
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

    /* Nota de aprendizaje.
     * Autoriza el acceso al modelo antes de preparar su detalle, fechas y opciones de
     * aviso.
     */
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
            'today' => $today,
            'charges' => $this->upcomingCharges($subscription, $recurrence, $today),
            'resumeSuggestion' => $subscription->status === 'paused'
                ? $recurrence->resumeSuggestion($subscription, $today)
                : null,
            'nextRenewal' => $recurrence->next($subscription, $today),
        ]);
    }

    public function edit(Request $request, Subscription $subscription): View
    {
        Gate::authorize('update', $subscription);

        return $this->form($request, $subscription, $subscription->loadMissing('catalogService.category')->catalogService);
    }

    /* Nota de aprendizaje.
     * Verifica el permiso sobre la suscripción y aplica un cambio de datos y programación
     * con historial.
     */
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

    /* Nota de aprendizaje.
     * Valida la transición de estado y conserva el contexto efectivo necesario para
     * reconstruir fechas posteriores.
     */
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
        // Usa el mismo bloqueo de fila que edición y cambios de estado. Las claves
        // foráneas eliminan los registros vinculados dentro de la misma transacción.
        DB::transaction(function () use ($request, $subscription): void {
            Subscription::ownedBy($request->user())->lockForUpdate()->findOrFail($subscription->id)->delete();
        });

        return to_route('subscriptions.index')->with('status', __('subscriptions.deleted'));
    }

    private function form(Request $request, Subscription $item, ?CatalogService $service): View
    {
        $recurrence = app(Recurrence::class);
        $today = $recurrence->todayFor($request->user()->timezone);
        // El selector recupera la última elección válida cuando el formulario vuelve con errores.
        if ($request->old('from_picker')) {
            $id = $request->old('catalog_service_id');
            if ($id === null || $id === '') {
                $service = null;
            } elseif (filter_var($id, FILTER_VALIDATE_INT) && $service?->id !== (int) $id) {
                $service = CatalogService::available()->with('category.expenseSuggestion')->find((int) $id) ?? $service;
            }
        }

        $summary = session('subscription_summary');
        if ($summary === null && $item->exists) {
            $summary = $this->summary($item, $recurrence, $today);
        } elseif ($summary === null && ! $request->session()->hasOldInput()) {
            // El alta conserva la gráfica desde el primer render. Cero representa
            // un borrador sin importe; el precio real se valida al prever o guardar.
            $draft = new Subscription(['name'=>$service?->name ?? __('nova-lifecycle.custom'),
                'amount_minor'=>0, 'currency'=>$request->user()->currency, 'start_date'=>$today,
                'anchor_date'=>$today->addMonthNoOverflow(), 'frequency_unit'=>'month',
                'frequency_interval'=>1, 'status'=>'active', 'auto_renew'=>true]);
            $summary = $this->summary($draft, $recurrence, $today);
        }

        return view('subscriptions.form', [
            'summary' => $summary ?? [],
            'item' => $item, 'service' => $service,
            'picker' => \App\Support\CatalogOrder::apply(CatalogService::available(), popularFirst: false)
                ->with('category.expenseSuggestion')->get(),
            'canSetPlan' => Schema::hasColumn('subscriptions', 'plan'),
            'schedule' => $item->renewalSchedule(),
            'firstPaymentMade' => $item->exists ? $this->firstPaymentMade($item) : null,
            'selectedCategory' => $item->exists ? $item->expense_category_id : $service?->category?->expenseSuggestion?->id,
            'categories' => ExpenseCategory::visibleTo($request->user())->orderBy('name')->get(),
            'currencies' => ProfileController::CURRENCIES, 'units' => Recurrence::UNITS,
            'today' => $today->toDateString(),
        ]);
    }

    /* Nota de aprendizaje.
     * Interpreta campos del formulario antes de persistir, comprueba los datos
     * relacionados y valida calendario, frecuencia e importe.
     */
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

    /* Nota de aprendizaje.
     * Traduce las fechas y opciones del formulario al estado de dominio que entiende
     * Recurrence.
     */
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

    /* Nota de aprendizaje.
     * Construye un resumen a partir de la instancia calculada para que el usuario
     * compruebe su elección antes de guardar.
     */
    private function preview(Request $request, Subscription $item, Recurrence $recurrence): RedirectResponse|JsonResponse
    {
        $summary = $this->summary($item, $recurrence, $recurrence->todayFor($request->user()->timezone));
        if ($request->expectsJson()) {
            return response()->json($summary)->header('Cache-Control', 'no-store');
        }

        $route = $item->exists
            ? to_route('subscriptions.edit', $item)
            : to_route('subscriptions.create', array_filter(['service' => $item->catalogService?->slug]));

        return $route->withInput(FormFeedback::retainedInput($request))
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
            'plan' => $item->plan,
            'price' => MoneyAmount::display($item->amount_minor, $item->currency),
            'monthly' => $money($annual->dividedBy(12)),
            'annual' => $money($annual),
            'frequency' => trans('subscriptions.presets')[$item->frequency_interval.':'.$item->frequency_unit]
                ?? $item->frequency_interval.' · '.__('subscriptions.'.$item->frequency_unit),
            'next' => $local($next) ?? __('subscriptions.'.$recurrence->missingReason($item, $today)),
            'forecast' => $next ? $this->forecast($item, $recurrence, $today) : null,
            'trial' => $local($item->trial_end_date),
            'end' => $local($item->end_date),
        ];
    }

    /** Conserva cada importe en unidades menores y cuenta solo las fechas civiles programadas. */
    private function forecast(Subscription $item, Recurrence $recurrence, CarbonImmutable $today): array
    {
        $start = $today->startOfMonth();
        $months = [];
        for ($offset = 0; $offset < 12; $offset++) {
            $month = $start->addMonthsNoOverflow($offset)->locale(app()->getLocale());
            $months[$month->format('Y-m')] = ['minor' => 0, 'label' => $month->isoFormat('MMM YYYY'),
                'initial' => mb_strtoupper(mb_substr($month->isoFormat('MMM'), 0, 1))];
        }
        foreach ($recurrence->dates($item, $today, $start->addMonthsNoOverflow(12)->subDay()) as $date) {
            $months[$date->format('Y-m')]['minor'] += $item->amount_minor;
        }
        $total = array_sum(array_column($months, 'minor'));
        $maximum = max(1, max(array_column($months, 'minor')));
        foreach ($months as &$month) {
            $month['amount'] = MoneyAmount::display($month['minor'], $item->currency);
            $month['height'] = intdiv($month['minor'] * 100, $maximum);
        }
        unset($month);

        return ['months' => array_values($months), 'total' => MoneyAmount::display($total, $item->currency)];
    }

    /** Limita la lista de detalle a cinco cargos, conservando el ancla real de la suscripción. */
    private function upcomingCharges(Subscription $item, Recurrence $recurrence, CarbonImmutable $today): array
    {
        $charges = [];
        foreach ($recurrence->dates($item, $today, $today->max($item->anchor_date)->addYearsNoOverflow(500)) as $date) {
            $charges[] = $date;
            if (count($charges) === 5) {
                break;
            }
        }

        return $charges;
    }

    private function firstPaymentMade(Subscription $item): ?bool
    {
        return $item->renewalSchedule()['first_payment_made'];
    }

    /* Nota de aprendizaje.
     * Persiste suscripción e historial dentro de la misma unidad de trabajo.
     */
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
