<?php
/* Nota de aprendizaje.
 * Presenta el buzón y sus preferencias. Un identificador de entrega solo se interpreta
 * después de delimitar la consulta al usuario.
 */

namespace App\Http\Controllers;

use App\Enums\AccountAlertKind;
use App\Models\Subscription;
use App\Services\AlertPreferences;
use App\Services\InboxReading;
use App\Services\TelegramAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InboxController extends Controller
{
    private const TYPES = [
        'renew' => ['renewal', 'trial', 'expiry'],
        'summary' => ['weekly', 'monthly'],
        'account' => ['account', AccountAlertKind::NewAccess->value, AccountAlertKind::AlertPreferences->value, AccountAlertKind::Welcome->value],
    ];

    /** El contador es global para el titular y su valor se comparte con campana y lateral. */
    public function index(Request $request, AlertPreferences $preferences, TelegramAlerts $telegram): View
    {
        abort_unless($preferences->available(), 404);
        $data = $request->validate([
            ...$this->filterRules(), 'unread' => ['nullable', 'boolean'],
        ]);
        $filter = $this->filters($data);
        $owner = $request->user();
        $query = $preferences->inbox($owner);
        $inboxUnread = $preferences->unreadCount($owner);
        if ($filter['status'] === 'unread') {
            $query->whereNull('alert_deliveries.read_at');
        } elseif ($filter['status'] === 'read') {
            $query->whereNotNull('alert_deliveries.read_at');
        }
        if ($filter['type'] !== 'all') {
            $query->whereIn('subscription_alerts.kind', self::TYPES[$filter['type']]);
        }
        $alerts = $preferences->recentInbox($query)->simplePaginate(25)->appends($this->query($filter));

        $prefs = $preferences->forUser($owner);
        $telegramLinked = Schema::hasTable('telegram_alert_links') && $telegram->isLinked($owner);
        $channels = array_filter(AlertPreferences::CHANNELS, fn ($channel) => $prefs[$channel]
            && ($channel !== 'telegram' || ($telegramLinked && $telegram->available())));
        $next = $preferences->nextInboxReminder($owner, $channels);
        $contracts = $preferences->inboxSubscriptions($owner, $alerts->pluck('subscription_id')->push($next?->subscription_id)->filter()->all());

        return view('inbox.index', compact('alerts', 'contracts', 'inboxUnread', 'filter', 'prefs', 'telegramLinked', 'next') + [
            'undo' => $this->undoReceipt($request),
        ]);
    }

    public function update(Request $request, AlertPreferences $preferences, InboxReading $reading, int $delivery): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $data = $request->validate(['read' => ['required', 'boolean'], ...$this->filterRules()]);
        $change = $reading->update($request->user(), $delivery, (bool) $data['read']);

        return $this->afterChange($request, $data, $change, $delivery);
    }

    public function readAll(Request $request, AlertPreferences $preferences, InboxReading $reading): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $data = $request->validate($this->filterRules());

        return $this->afterChange($request, $data, $reading->readAll($request->user()));
    }

    public function undo(Request $request, AlertPreferences $preferences, InboxReading $reading): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $data = $request->validate(['receipt' => ['required', 'string', 'size:32'], ...$this->filterRules()]);
        $receipt = $this->undoReceipt($request);
        $target = to_route('inbox.index', $this->query($this->filters($data)));
        if ($receipt === null || ! hash_equals($receipt['token'], $data['receipt'])) {
            return $target->with('status', __('inbox_nova.undo_stale'));
        }

        $request->session()->forget('inbox.undo');
        $restored = $reading->undo($request->user(), $receipt);

        return $target->with('status', __('inbox_nova.'.($restored ? 'undone' : 'undo_stale')))
            ->with('inbox_focus', $receipt['bulk'] ? 'all' : $receipt['ids'][0]);
    }

    public function channel(Request $request, AlertPreferences $preferences, TelegramAlerts $telegram): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $data = $request->validate([
            'channel' => ['required', Rule::in(AlertPreferences::CHANNELS)], 'enabled' => ['required', 'boolean'],
            ...$this->filterRules(),
        ]);
        if ($data['channel'] === 'telegram' && (bool) $data['enabled']) {
            abort_unless(Schema::hasTable('telegram_alert_links') && $telegram->isLinked($request->user()), 403);
        }
        $preferences->setUserChannel($request->user(), $data['channel'], (bool) $data['enabled']);

        return to_route('inbox.index', $this->query($this->filters($data)))->with('status', __('alerts.saved'));
    }

    private function filterRules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['all', 'unread', 'read'])],
            'type' => ['nullable', Rule::in(['all', ...array_keys(self::TYPES)])],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    private function filters(array $data): array
    {
        return ['status' => $data['status'] ?? (!empty($data['unread']) ? 'unread' : 'all'),
            'type' => $data['type'] ?? 'all', 'page' => $data['page'] ?? null];
    }

    private function query(array $filter): array
    {
        return array_filter($filter, fn ($value) => $value !== null && $value !== 'all');
    }

    /** El comprobante vive cinco minutos en la sesión que realizó la acción. */
    private function undoReceipt(Request $request): ?array
    {
        $receipt = $request->session()->get('inbox.undo');

        return $receipt && $receipt['owner'] === $request->user()->id && $receipt['until'] >= now()->timestamp
            ? $receipt : null;
    }

    private function afterChange(Request $request, array $data, ?array $change, int|string $focus = 'all'): RedirectResponse
    {
        if ($change !== null) {
            $request->session()->put('inbox.undo', $change + [
                'token' => Str::random(32), 'owner' => $request->user()->id, 'until' => now()->addMinutes(5)->timestamp,
            ]);
        }
        $filter = $this->filters($data);
        // En vistas filtradas una acción puede retirar la última fila de la página.
        if ($filter['status'] !== 'all') {
            $filter['page'] = null;
        }

        return to_route('inbox.index', $this->query($filter))->with('inbox_focus', $focus);
    }

    public function settings(Request $request, AlertPreferences $preferences, TelegramAlerts $telegram): View
    {
        abort_unless($preferences->available(), 404);

        return view('inbox.settings', [
            'preferences' => $preferences->forUser($request->user()), 'days' => AlertPreferences::DAYS,
            'telegramAvailable' => $telegram->available(),
            // La lista usa el mismo titular que la bandeja. Los días siguen en el ajuste de cada cuota.
            'subscriptions' => Subscription::ownedBy($request->user())->where('status', 'active')->where('auto_renew', true)
                ->with('catalogService')->leftJoin('subscription_alert_settings as rules', 'subscriptions.id', '=', 'rules.subscription_id')
                ->select('subscriptions.*', 'rules.enabled as alerts_enabled')->orderBy('subscriptions.name')
                ->orderBy('subscriptions.id')->simplePaginate(25),
            'telegramLinked' => Schema::hasTable('telegram_alert_links') && $telegram->isLinked($request->user()),
        ]);
    }

    public function saveSettings(Request $request, AlertPreferences $preferences): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $preferences->updateUser($request);

        return to_route('inbox.settings')->with('status', __('alerts.saved'));
    }

    public function toggleSubscription(Request $request, Subscription $subscription, AlertPreferences $preferences): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        Gate::authorize('update', $subscription);
        $data = $request->validate(['enabled' => ['required', 'boolean'], 'page' => ['nullable', 'integer', 'min:1']]);
        $preferences->setSubscriptionEnabled($subscription, (bool) $data['enabled']);

        return to_route('inbox.settings', ['page' => $data['page'] ?? null])->with('status', __('alerts.saved'));
    }

    public function saveSubscription(Request $request, Subscription $subscription, AlertPreferences $preferences): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        Gate::authorize('update', $subscription);
        $preferences->updateSubscription($request, $subscription);

        return to_route('subscriptions.show', $subscription)->with('status', __('alerts.saved'));
    }
}
