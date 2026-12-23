<?php

namespace App\Providers;

use App\Enums\Rank;
use App\Models\User;
use App\Support\AccountMail;
use App\Support\AccountOrigin;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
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

        VerifyEmail::createUrlUsing(fn (User $account): string => AccountOrigin::urls()->temporarySignedRoute(
            'verification.verify',
            now()->addMinutes(config('auth.verification.expire', 60)),
            ['id' => $account->getKey(), 'hash' => sha1($account->getEmailForVerification())],
        ));
        VerifyEmail::toMailUsing(fn (User $account, string $url): MailMessage => AccountMail::make('verify', $url));
        ResetPassword::toMailUsing(fn (User $account, string $token): MailMessage => AccountMail::make('reset', AccountOrigin::urls()->route('password.reset', [
            'token' => $token, 'email' => $account->getEmailForPasswordReset(),
        ])));

        RateLimiter::for('registration', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));
        RateLimiter::for('telegram-start', fn (Request $request) => Limit::perMinutes(10, 4)->by($request->user()->id));
        RateLimiter::for('telegram-confirm', fn (Request $request) => Limit::perMinutes(10, 8)->by($request->user()->id));
        RateLimiter::for('telegram-test', fn (Request $request) => Limit::perMinutes(15, 1)->by($request->user()->id));
        RateLimiter::for('telegram-webhook', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        RateLimiter::for('login', function (Request $request): array {
            $email = $request->input('email');
            $normalized = is_string($email) ? Str::lower(trim($email)) : '';

            return [
                Limit::perMinute(15)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('account:'.$normalized.'|'.$request->ip()),
            ];
        });
    }
}
