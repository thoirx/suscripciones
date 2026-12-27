<?php

/* Nota de aprendizaje. Registra capacidades y cuotas de Telegram. Identidad utiliza su propio almacén. */

namespace App\Providers;

use App\Enums\Rank;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (Rank::SysOp->permissions() as $permission) {
            Gate::define($permission, fn (User $user): bool => $user->hasAccessPermission($permission));
        }

        RateLimiter::for('telegram-start', fn (Request $request) => Limit::perMinutes(10, 4)->by($request->user()->id));
        RateLimiter::for('telegram-confirm', fn (Request $request) => Limit::perMinutes(10, 8)->by($request->user()->id));
        RateLimiter::for('telegram-test', fn (Request $request) => Limit::perMinutes(15, 1)->by($request->user()->id));
        RateLimiter::for('telegram-webhook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

    }
}
