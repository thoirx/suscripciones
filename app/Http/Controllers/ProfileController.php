<?php

/* Nota de aprendizaje. Actualiza preferencias y credenciales del titular. El cambio de correo exige volver a verificar la cuenta. */

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\AccountCodes;
use App\Services\AccessAudit;
use App\Services\AlertPreferences;
use App\Services\GlobalSettings;
use App\Services\ManageAccountAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public const CURRENCIES = ['EUR', 'USD', 'GBP', 'CAD', 'AUD', 'MXN', 'JPY', 'CHF', 'BRL'];

    public function edit(Request $request): View
    {
        return view('auth.profile', [
            'account' => $request->user(),
            'currencies' => self::CURRENCIES,
            'zones' => \DateTimeZone::listIdentifiers(),
        ]);
    }

    public function update(Request $request, ManageAccountAccess $access, AccessAudit $audit, AccountCodes $codes): RedirectResponse
    {
        $email = $request->input('email');
        if (is_string($email)) {
            $request->merge(['email' => Str::lower(trim($email))]);
        }

        $actor = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:254', Rule::unique('users')->ignore($actor)],
            'currency' => ['required', Rule::in(self::CURRENCIES)],
            'locale' => ['sometimes', Rule::in(config('app.supported_locales'))],
            'timezone' => ['required', 'timezone:all'],
            'current_password' => [Rule::requiredIf($request->input('email') !== $actor->email), 'nullable', 'current_password'],
        ]);
        $pending = DB::transaction(function () use ($data, $actor, $access, $audit, $codes): ?User {
            $access->lockPolicy();
            $account = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($account->status === AccountStatus::Active && $account->auth_version === $actor->auth_version, 403);
            $changed = $account->email !== $data['email'];
            if ($changed) {
                $access->ensureSysOpSurvives($account);
                $codes->revoke($account);
                $account->forceFill([
                    'email_verified_at' => null, 'approved_at' => null,
                    'status' => AccountStatus::Verification,
                    'auth_version' => $account->auth_version + 1,
                    'remember_token' => null,
                ]);
                $audit->record($account, 'user.email-change', 'user', $account->id);
            }
            $account->forceFill(collect($data)->only(['name', 'email', 'currency', 'timezone', 'locale'])->all())->save();

            return $changed ? $account : null;
        }, 3);
        if (isset($data['locale'])) $request->session()->forget('locale');
        if ($pending) {
            $request->session()->put('auth_version', $pending->auth_version);
            $request->session()->regenerate();
            // Se pasa la IP efectiva antes de salir del flujo de cambio de correo.
            $pending->sendEmailVerificationNotification($request->ip());

            return to_route('account.status');
        }

        return to_route('profile.edit')->with('status', __('account.profile_saved'));
    }

    /** Restablece preferencias generales sin alterar identidad, avisos por servicio ni sesiones. */
    public function restorePreferences(Request $request, AlertPreferences $preferences): RedirectResponse
    {
        $actor = $request->user();
        DB::transaction(function () use ($actor, $preferences): void {
            $account = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($account->status === AccountStatus::Active && $account->auth_version === $actor->auth_version, 403);
            $account->forceFill(GlobalSettings::identityDefaults() + ['currency' => 'EUR'])->save();
            if ($preferences->available()) {
                $preferences->restoreUser($account);
            }
        }, 3);
        $request->session()->forget('locale');

        return to_route('profile.edit')->with('status', __('profile_settings.restored'));
    }

    public function password(Request $request, AccessAudit $audit, AccountCodes $codes): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'max:72', PasswordRule::min(12)],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ]);
        $actor = $request->user();
        $version = DB::transaction(function () use ($data, $actor, $audit, $codes): int {
            $account = User::query()->lockForUpdate()->findOrFail($actor->id);
            abort_unless($account->status === AccountStatus::Active && $account->auth_version === $actor->auth_version, 403);
            $codes->revoke($account);
            $account->forceFill([
                'password' => $data['password'],
                'auth_version' => $account->auth_version + 1,
                'remember_token' => null,
            ])->save();
            $audit->record($account, 'user.change-password', 'user', $account->id);

            return $account->auth_version;
        }, 3);
        $request->session()->put('auth_version', $version);
        $request->session()->regenerate();

        return to_route('profile.security')->with('status', __('account.password_changed'));
    }
}
