<?php

namespace App\Providers;

use App\Enums\Rank;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (Rank::SysOp->permissions() as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasAccessPermission($permission));
        }

        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        RateLimiter::for('telegram-start', fn (Request $request) => Limit::perMinutes(10, 4)->by($request->user()->id));
        RateLimiter::for('telegram-confirm', fn (Request $request) => Limit::perMinutes(10, 8)->by($request->user()->id));
        RateLimiter::for('telegram-test', fn (Request $request) => Limit::perMinutes(15, 1)->by($request->user()->id));
        RateLimiter::for('telegram-webhook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        RateLimiter::for('reset-issue', fn (Request $request) => [
            Limit::perMinute(6)->by('ip:'.$request->ip()),
            Limit::perHour(5)->by($this->resetAccountKey($request)),
        ]);
        RateLimiter::for('reset-redeem', fn (Request $request) => [
            Limit::perMinute(6)->by('ip:'.$request->ip()),
            Limit::perMinutes(15, 8)->by($this->resetAccountKey($request)),
        ]);
        RateLimiter::for('verify-issue', fn (Request $request) => [
            Limit::perMinute(3)->by('ip:'.$request->ip()),
            Limit::perHour(5)->by('account:'.$request->user()->id),
        ]);
        RateLimiter::for('verify-redeem', fn (Request $request) => [
            Limit::perMinute(6)->by('ip:'.$request->ip()),
            Limit::perMinutes(15, 8)->by('account:'.$request->user()->id),
        ]);

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $normalized = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(15)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.$normalized.'|'.$request->ip()),
            ];
        });
    }

    private function resetAccountKey(Request $request): string
    {
        $email = $request->isJson() ? $request->json('email') : ($request->request->all()['email'] ?? null);
        $normalized = is_string($email) ? Str::lower(trim(substr($email, 0, 1024))) : '';

        return 'account:'.hash_hmac('sha256', $normalized, config('app.key'));
    }
}
