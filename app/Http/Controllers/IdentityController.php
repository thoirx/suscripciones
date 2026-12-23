<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\AccessAudit;
use App\Services\ManageAccountAccess;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

use function Illuminate\Support\defer;

class IdentityController extends Controller
{
    public function register(Request $request): RedirectResponse
    {
        abort_unless(ManageAccountAccess::registrationOpen(), 403);
        $this->normalizeEmail($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'confirmed', 'max:72', PasswordRule::min(12)],
        ]);
        $user = new User($data);
        $locale = $request->session()->get('locale');
        if (in_array($locale, config('app.supported_locales'), true)) {
            $user->locale = $locale;
        }
        try {
            $user->save();
        } catch (UniqueConstraintViolationException $exception) {
            if (! User::query()->useWritePdo()->where('email', $user->email)->exists()) {
                throw $exception;
            }
        }

        if ($user->exists) {
            DB::afterCommit(fn () => defer(fn () => event(new Registered($user))));
        }

        return to_route('login')->with('status', __('account.registration_received'));
    }

    public function login(Request $request, AccessAudit $audit): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254'], 'password' => ['required', 'string', 'max:72']]);
        if (! Auth::attemptWhen($data, fn (User $user): bool => ! $user->status->restricted())) {
            return back()->withErrors(['email' => __('account.credentials')])->onlyInput('email');
        }
        $request->session()->regenerate();
        $audit->record($request->user(), 'user.login', 'user', $request->user()->id);

        $fallback = $request->user()->status === AccountStatus::Active ? 'home' : 'account.status';

        return redirect()->intended(route($fallback));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }

    public function status(Request $request): View
    {
        return view('auth.status', ['account' => $request->user()]);
    }

    public function verify(Request $request, string $id, string $hash, ManageAccountAccess $access, AccessAudit $audit): RedirectResponse
    {
        abort_unless((string) $request->user()->getKey() === $id, 403);
        $verified = DB::transaction(function () use ($id, $hash, $access, $audit): ?User {
            $manual = $access->lockPolicy();
            $user = User::query()->lockForUpdate()->findOrFail($id);
            abort_unless(hash_equals(sha1($user->getEmailForVerification()), $hash) && ! $user->status->restricted(), 403);
            if ($user->hasVerifiedEmail()) {
                return null;
            }

            abort_unless($user->status === AccountStatus::Verification, 403);
            $user->forceFill([
                'email_verified_at' => now(),
                'status' => $manual ? AccountStatus::Approval : AccountStatus::Active,
            ])->save();
            $audit->record($user, 'user.verify', 'user', $user->id);

            return $user;
        }, 3);
        if ($verified) {
            event(new Verified($verified));
        }

        return to_route('account.status');
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($request->user()->status === AccountStatus::Verification) {
            $request->user()->sendEmailVerificationNotification();
        }

        return to_route('account.status')->with('status', __('account.mail_requested'));
    }

    public function forgot(Request $request): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate(['email' => ['required', 'email:rfc', 'max:254']]);
        Password::sendResetLink($data);

        return back()->with('status', __('account.reset_requested'));
    }

    public function reset(Request $request, AccessAudit $audit): RedirectResponse
    {
        $this->normalizeEmail($request);
        $data = $request->validate([
            'email' => ['required', 'email:rfc', 'max:254'],
            'token' => ['required', 'string'],
            'password' => ['required', 'confirmed', 'max:72', PasswordRule::min(12)],
        ]);

        $result = DB::transaction(function () use ($data, $audit): string {
            User::query()->where('email', $data['email'])->lockForUpdate()->first();

            return Password::reset($data, function (User $account, string $password) use ($audit): void {
                $account->forceFill([
                    'password' => Hash::make($password),
                    'auth_version' => $account->auth_version + 1,
                    'remember_token' => null,
                ])->save();
                $audit->record($account, 'user.reset-password', 'user', $account->id);
            });
        }, 3);

        return $result === Password::PASSWORD_RESET
            ? to_route('login')->with('status', __('account.password_changed'))
            : back()->withErrors(['email' => __('account.invalid_reset')])->onlyInput('email');
    }

    private function normalizeEmail(Request $request): void
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => Str::lower(trim($request->input('email')))]);
        }
    }
}
