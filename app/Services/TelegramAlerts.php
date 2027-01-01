<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/** Vincula y revoca chats privados. El despacho de recordatorios comparte el bloqueo del titular. */
class TelegramAlerts
{
    public function __construct(private AccessAudit $audit, private AlertPreferences $preferences) {}

    public function available(): bool
    {
        return config('alerts.telegram.enabled')
            && preg_match('/\A[A-Za-z][A-Za-z0-9_]{4,31}\z/D', (string) config('alerts.telegram.username')) === 1
            && preg_match('/\A[0-9]+:[A-Za-z0-9_-]+\z/D', (string) config('alerts.telegram.token')) === 1
            && preg_match('/\A[A-Za-z0-9_-]{16,256}\z/D', (string) config('alerts.telegram.webhook_secret')) === 1
            && Schema::hasTable('telegram_alert_links');
    }

    public function isLinked(User $user): bool
    {
        return DB::table('telegram_alert_links')->where('user_id', $user->id)->exists();
    }

    public function start(User $user, string $sessionId): string
    {
        $code = bin2hex(random_bytes(24));
        DB::table('telegram_link_challenges')->upsert([[
            'user_id' => $user->id, 'challenge' => hash('sha256', $code), 'browser' => hash('sha256', $sessionId),
            'expires_at' => now()->addMinutes(10), 'chat' => null, 'confirmation' => null,
        ]], ['user_id']);

        return 'https://t.me/'.config('alerts.telegram.username').'?start='.$code;
    }

    public function claim(int $updateId, string $code, string $chat): void
    {
        $proof = DB::transaction(function () use ($updateId, $code, $chat): ?array {
            $new = DB::table('telegram_alert_updates')->insertOrIgnore(['update_id' => $updateId, 'received_at' => now()]);
            if ($new !== 1) return null;
            $challenge = DB::table('telegram_link_challenges')->where('challenge', hash('sha256', $code))
                ->where('expires_at', '>', now())->whereNull('chat')->lockForUpdate()->first();
            if (! $challenge) return null;
            $user = User::find($challenge->user_id);
            if (! $user || $user->status !== AccountStatus::Active || ! $user->hasVerifiedEmail()) return null;
            $confirmation = (string) random_int(10000000, 99999999);
            DB::table('telegram_link_challenges')->where('user_id', $user->id)->update([
                'chat' => Crypt::encryptString($chat), 'confirmation' => Hash::make($confirmation),
            ]);

            return [$user->preferredLocale(), $confirmation];
        });
        if ($proof) {
            $this->send($chat, __('alerts.telegram_code', ['code' => $proof[1]], $proof[0]));
        }
    }

    public function confirm(User $user, string $sessionId, string $code): void
    {
        DB::transaction(function () use ($user, $sessionId, $code): void {
            $current = User::query()->whereKey($user->id)->lockForUpdate()->sole();
            $challenge = DB::table('telegram_link_challenges')->where('user_id', $user->id)
                ->where('expires_at', '>', now())->lockForUpdate()->first();
            if ($current->status !== AccountStatus::Active || ! $current->hasVerifiedEmail()
                || ! $challenge?->confirmation || ! hash_equals($challenge->browser, hash('sha256', $sessionId))
                || ! Hash::check($code, $challenge->confirmation)) {
                throw ValidationException::withMessages(['telegram_code' => __('alerts.telegram_invalid')]);
            }
            $fingerprint = hash_hmac('sha256', Crypt::decryptString($challenge->chat), config('app.key'));
            if (DB::table('telegram_alert_links')->where('chat_fingerprint', $fingerprint)->where('user_id', '<>', $user->id)->exists()) {
                throw ValidationException::withMessages(['telegram_code' => __('alerts.telegram_invalid')]);
            }
            $previous = DB::table('telegram_alert_links')->where('user_id', $user->id)->value('chat_fingerprint');
            if ($previous !== null && $previous !== $fingerprint) {
                $this->preferences->cancelChannels($user, ['telegram']);
            }
            // Se reemplaza solo el vínculo del titular. Un conflicto de huella no reasigna otro chat.
            DB::table('telegram_alert_links')->where('user_id', $user->id)->delete();
            DB::table('telegram_alert_links')->insert([
                'user_id' => $user->id, 'chat_fingerprint' => $fingerprint, 'chat' => $challenge->chat, 'linked_at' => now(),
            ]);
            DB::table('telegram_link_challenges')->where('user_id', $user->id)->delete();
            $this->audit->record($user, 'telegram.link', 'user', $user->id);
        });
    }

    public function revoke(User $user): void
    {
        DB::transaction(function () use ($user): void {
            User::query()->whereKey($user->id)->lockForUpdate()->sole();
            DB::table('telegram_link_challenges')->where('user_id', $user->id)->delete();
            DB::table('telegram_alert_links')->where('user_id', $user->id)->delete();
            DB::table('alert_preferences')->where('user_id', $user->id)->update(['telegram' => false]);
            $this->preferences->cancelChannels($user, ['telegram']);
            $this->audit->record($user, 'telegram.revoke', 'user', $user->id);
        });
    }

    public function test(User $user): void
    {
        $this->sendToUser($user, __('alerts.telegram_test_message', [], $user->preferredLocale()));
        $this->audit->record($user, 'telegram.test', 'user', $user->id);
    }

    public function notify(User $user, string $kind, ?string $name, CarbonImmutable $date, string $url): void
    {
        if (! $this->available()) throw new AlertDeliveryException('skipped');
        $locale = $user->preferredLocale();
        $message = $name === null ? __('alerts.digest_message', [], $locale) : __('alerts.event_message', [
            'name' => $name, 'date' => $date->locale($locale)->isoFormat('LL'),
        ], $locale);
        $this->sendToUser($user, __('alerts.kind_'.$kind, [], $locale)."\n".$message."\n".$url);
    }

    private function sendToUser(User $user, string $text): void
    {
        $value = DB::table('telegram_alert_links')->where('user_id', $user->id)->value('chat');
        if (! $value) throw new AlertDeliveryException('skipped');
        $this->send(Crypt::decryptString($value), $text);
    }

    private function send(string $chat, string $message): void
    {
        try {
            $response = Http::withoutRedirecting()->connectTimeout(3)->timeout(7)->post(
                'https://api.telegram.org/bot'.config('alerts.telegram.token').'/sendMessage',
                ['chat_id' => $chat, 'text' => $message, 'link_preview_options' => ['is_disabled' => true]],
            );
        } catch (ConnectionException) {
            throw new AlertDeliveryException('uncertain');
        }

        if ($response->successful() && $response->json('ok') === true) return;
        throw new AlertDeliveryException(match (true) {
            $response->status() === 429 => 'retry',
            $response->status() >= 400 && $response->status() < 500 => 'failed',
            default => 'uncertain',
        });
    }
}
