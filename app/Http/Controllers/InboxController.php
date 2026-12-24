<?php

namespace App\Http\Controllers;

use App\Models\Subscription;
use App\Services\AlertPreferences;
use App\Services\TelegramAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class InboxController extends Controller
{
    public function index(Request $request, AlertPreferences $preferences): View
    {
        abort_unless($preferences->available(), 404);
        $filter = $request->validate(['unread' => ['nullable', 'boolean']]);
        $query = $preferences->inbox($request->user());
        $unread = (clone $query)->whereNull('alert_deliveries.read_at')->count();
        $alerts = $query->when($filter['unread'] ?? false, fn ($rows) => $rows->whereNull('alert_deliveries.read_at'))
            ->select('subscription_alerts.*', 'alert_deliveries.id as delivery_id', 'alert_deliveries.read_at')
            ->orderByDesc('alert_deliveries.id')->simplePaginate(25)->withQueryString();

        $contracts = Subscription::ownedBy($request->user())->whereKey($alerts->pluck('subscription_id')->filter()->all())
            ->with('catalogService.category')->get()->keyBy('id');

        return view('inbox.index', compact('alerts', 'contracts', 'unread', 'filter'));
    }

    public function update(Request $request, AlertPreferences $preferences, int $delivery): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $request->validate(['read' => ['required', 'boolean']]);
        $id = $preferences->inbox($request->user())->where('alert_deliveries.id', $delivery)->value('alert_deliveries.id');
        abort_if($id === null, 404);
        DB::table('alert_deliveries')->where('id', $id)->update(['read_at' => $request->boolean('read') ? now() : null]);

        return to_route('inbox.index');
    }

    public function readAll(Request $request, AlertPreferences $preferences): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $alerts = DB::table('subscription_alerts')->where('user_id', $request->user()->id)->select('id');
        DB::table('alert_deliveries')->whereIn('subscription_alert_id', $alerts)->where(['channel' => 'web', 'status' => 'sent'])
            ->whereNull('read_at')->update(['read_at' => now()]);

        return to_route('inbox.index');
    }

    public function settings(Request $request, AlertPreferences $preferences, TelegramAlerts $telegram): View
    {
        abort_unless($preferences->available(), 404);

        return view('inbox.settings', [
            'preferences' => $preferences->forUser($request->user()), 'days' => AlertPreferences::DAYS,
            'telegramAvailable' => $telegram->available(),
            'telegramLinked' => \Illuminate\Support\Facades\Schema::hasTable('telegram_alert_links') && $telegram->isLinked($request->user()),
        ]);
    }

    public function saveSettings(Request $request, AlertPreferences $preferences): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        $preferences->updateUser($request);

        return to_route('inbox.settings')->with('status', __('alerts.saved'));
    }

    public function saveSubscription(Request $request, Subscription $subscription, AlertPreferences $preferences): RedirectResponse
    {
        abort_unless($preferences->available(), 404);
        Gate::authorize('update', $subscription);
        $preferences->updateSubscription($request, $subscription);

        return to_route('subscriptions.show', $subscription)->with('status', __('alerts.saved'));
    }
}
