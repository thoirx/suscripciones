<?php

namespace App\Http\Controllers;

use App\Services\AlertDeliveryException;
use App\Services\TelegramAlerts;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class TelegramAlertsController extends Controller
{
    public function start(Request $request, TelegramAlerts $telegram): RedirectResponse
    {
        abort_unless($telegram->available(), 404);

        return to_route('inbox.settings')->with('telegram_start', $telegram->start($request->user(), $request->session()->getId()));
    }

    public function confirm(Request $request, TelegramAlerts $telegram): RedirectResponse
    {
        abort_unless($telegram->available(), 404);
        $data = $request->validate(['telegram_code' => ['required', 'string', 'regex:/\A[0-9]{8}\z/D']]);
        try {
            $telegram->confirm($request->user(), $request->session()->getId(), $data['telegram_code']);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['telegram_code' => __('alerts.telegram_invalid')]);
        }

        return to_route('inbox.settings')->with('status', __('alerts.telegram_linked'));
    }

    public function revoke(Request $request, TelegramAlerts $telegram): RedirectResponse
    {
        abort_unless(\Illuminate\Support\Facades\Schema::hasTable('telegram_alert_links'), 404);
        $telegram->revoke($request->user());

        return to_route('inbox.settings')->with('status', __('alerts.telegram_revoked'));
    }

    public function test(Request $request, TelegramAlerts $telegram): RedirectResponse
    {
        abort_unless($telegram->available(), 404);
        try {
            $telegram->test($request->user());
        } catch (AlertDeliveryException) {
            throw ValidationException::withMessages(['telegram' => __('alerts.telegram_delivery_failed')]);
        }

        return to_route('inbox.settings')->with('status', __('alerts.telegram_delivered'));
    }

    public function webhook(Request $request, TelegramAlerts $telegram): Response
    {
        abort_unless($telegram->available(), 404);
        abort_unless(hash_equals(config('alerts.telegram.webhook_secret'), (string) $request->header('X-Telegram-Bot-Api-Secret-Token')), 403);
        $updateId = $request->input('update_id');
        $chat = $request->input('message.chat.id');
        $from = $request->input('message.from.id');
        $text = $request->input('message.text');
        if (is_int($updateId) && $updateId >= 0 && $request->input('message.chat.type') === 'private'
            && is_int($chat) && $chat > 0 && $chat === $from && is_string($text)
            && preg_match('/\A\/start ([a-f0-9]{48})\z/D', $text, $match)) {
            try {
                $telegram->claim($updateId, $match[1], (string) $chat);
            } catch (AlertDeliveryException) {
                // The user can restart the handshake if a confirmation message is unavailable.
            }
        }

        return response()->noContent();
    }
}
