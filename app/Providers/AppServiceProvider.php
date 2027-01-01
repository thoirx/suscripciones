<?php

/* Nota de aprendizaje. Registra capacidades y cuotas de Telegram. Identidad utiliza su propio almacén. */

namespace App\Providers;

use App\Enums\Rank;
use App\Listeners\CollectMonitorSignals;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Http\Events\RequestHandled;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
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

        // La auditoría administrativa se limita al acceso de gestión vigente del SysOp.
        Gate::define('view-audit', fn (User $user): bool =>
            $user->rank === Rank::SysOp && $user->hasAccessPermission('manage-ranks'));

        // Los ajustes de plataforma exceden la gestión delegable de altas.
        Gate::define('manage-global-settings', fn (User $user): bool =>
            $user->rank === Rank::SysOp && $user->hasAccessPermission('approval-policy'));

        // El permiso solo habilita la lectura agregada. No concede gestión ni acceso a datos de titulares.
        Gate::define('view-monitor', fn (User $user): bool =>
            $user->rank === Rank::SysOp && $user->hasAccessPermission('manage-ranks'));
        Event::listen(RequestHandled::class, [CollectMonitorSignals::class, 'requestHandled']);
        Event::listen(MessageSent::class, [CollectMonitorSignals::class, 'messageSent']);
        // El cupo común limita el coste sin guardar IP, sesión ni una huella por navegador.
        RateLimiter::for('monitor-vitals', fn () =>
            config('monitor.enabled') ? Limit::perMinute(180)->by('monitor-vitals') : Limit::none());

        RateLimiter::for('telegram-start', fn (Request $request) => Limit::perMinutes(10, 4)->by($request->user()->id));
        RateLimiter::for('telegram-confirm', fn (Request $request) => Limit::perMinutes(10, 8)->by($request->user()->id));
        RateLimiter::for('telegram-test', fn (Request $request) => Limit::perMinutes(15, 1)->by($request->user()->id));
        RateLimiter::for('telegram-webhook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

    }
}
