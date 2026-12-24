<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Http\Middleware\VerifyTurnstile;
use App\Models\User;
use App\Services\AccessAudit;
use App\Services\AccountCodes;
use App\Services\ManageAccountAccess;
use Closure;
use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Events\Verified;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

use function Illuminate\Support\defer;

class IdentityController extends Controller
{
    private const RESET_PROOF = 'password_challenge_until';

    public function register(Request $request, ManageAccountAccess $access): RedirectResponse
    {
        abort_unless(ManageAccountAccess::registrationOpen(), 403);
        $input = $this->body($request);
        $locale = $request->session()->get('locale');

        try {
            $user = DB::transaction(function () use ($access, $input, $locale): User {
                $access->lockPolicy();
                abort_unless(ManageAccountAccess::registrationOpen(), 403);

                $data = $this->validateRegistration($input);
                $user = new User([
                    'name' => trim($data['name']),
                    'email' => $data['email'],
                    'password' => $data['password'],
                ]);
                if (in_array($locale, config('app.supported_locales'), true)) {
                    $user->locale = $locale;
                }
                $user->save();

                return $user;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $email = $input['email'] ?? null;
            if (is_string($email) && User::query()->useWritePdo()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => __('feedback.email_taken')]);
            }

            throw $exception;
        }

        DB::afterCommit(fn () => defer(fn () => event(new Registered($user))));

        return to_route('login')->with('status', __('account.registration_received'));
    }

    private function validateRegistration(array $input): array
    {
        return Validator::make($input, [
            'name' => ['bail', 'required', 'string', 'max:120', function (string $attribute, string $value, Closure $fail): void {
                if (User::query()->whereRaw('LOWER(TRIM(name)) = LOWER(?)', [trim($value)])->exists()) {
                    $fail('feedback.name_taken')->translate();
                }
            }],
            'email' => ['bail', 'required', 'email:rfc', 'max:254', Rule::unique(User::class)],
            'password' => ['required', 'max:72', PasswordRule::min(12)],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ], [
            'name.required' => __('feedback.name_required'),
            'email.required' => __('feedback.email_required'),
            'email.email' => __('feedback.email_format'),
            'email.unique' => __('feedback.email_taken'),
            'password.required' => __('feedback.password_required'),
            'password.min' => __('feedback.password_minimum'),
            'password.max' => __('feedback.password_maximum'),
            'password_confirmation.required' => __('feedback.confirmation_required'),
            'password_confirmation.same' => __('feedback.confirmation'),
        ])->validate();
    }

    public function login(Request $request, AccessAudit $audit): HttpResponse
    {
        $data = Validator::make($this->body($request), ['email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:72']])->validate();
        if (! Auth::attemptWhen($data, fn (User $user): bool => ! $user->status->restricted())) {
            return FormFeedback::reject($request, ['email' => [__('account.credentials')]]);
        }
        $request->session()->regenerate();
        $audit->record($request->user(), 'user.login', 'user', $request->user()->id);

        return to_route($this->loginDestination($request));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('home');
    }

    public function status(Request $request): Response
    {
        return $this->codePage('auth.status', ['account' => $request->user()]);
    }

    public function verify(Request $request, AccountCodes $codes): HttpResponse
    {
        $input = Validator::make($this->body($request), ['account_code' => ['required', 'string', 'regex:'.AccountCodes::FORMAT]]);
        $account = $input->fails() ? null : $codes->verify($request->user(), $input->validated()['account_code']);
        if (! $account) {
            return FormFeedback::reject($request, ['account_code' => [__('account.invalid_code')]]);
        }

        event(new Verified($account));

        return to_route('account.status');
    }

    public function resend(Request $request): RedirectResponse
    {
        if ($request->user()->status === AccountStatus::Verification) {
            $request->user()->sendEmailVerificationNotification();
        }

        return to_route('account.status')->with('status', __('account.mail_requested'));
    }

    public function forgot(Request $request, AccountCodes $codes): HttpResponse
    {
        $input = Validator::make($this->body($request), ['email' => ['required', 'email:rfc', 'max:254']]);
        if ($input->fails()) {
            return FormFeedback::reject($request, $input->errors()->toArray());
        }

        $email = $input->validated()['email'];
        defer(fn () => $codes->requestReset($email));

        return to_route('password.request')->with('status', __('account.reset_requested'));
    }

    public function resetForm(Request $request): Response
    {
        if (! $this->hasResetProof($request)) {
            return response()->view('auth.form', ['mode' => 'reset-challenge'], 200, [
                'Cache-Control' => 'private, no-store', 'Referrer-Policy' => 'no-referrer',
            ]);
        }

        return $this->codePage('auth.form', ['mode' => 'reset']);
    }

    public function resetChallenge(Request $request): RedirectResponse
    {
        $request->session()->put(self::RESET_PROOF, now()->addMinutes(5)->timestamp);

        return to_route('password.reset');
    }

    public function reset(Request $request, AccountCodes $codes, Timebox $timebox): HttpResponse
    {
        if (! $this->hasResetProof($request)) {
            return to_route('password.reset');
        }

        $input = Validator::make($this->body($request), [
            'email' => ['required', 'email:rfc', 'max:254'],
            'account_code' => ['required', 'string', 'regex:'.AccountCodes::FORMAT],
            'password' => ['required', 'max:72', PasswordRule::min(12)],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ]);
        if ($input->fails()) {
            return FormFeedback::reject($request, $input->errors()->toArray());
        }
        $request->session()->forget(self::RESET_PROOF);
        $data = $input->validated();
        $reset = $timebox->call(fn () => $codes->reset($data['email'], $data['account_code'], $data['password']), 200_000);

        return $reset
            ? to_route('login')->with('status', __('account.password_changed'))
            : FormFeedback::reject($request, ['account_code' => [__('account.invalid_code')]]);
    }

    private function hasResetProof(Request $request): bool
    {
        return ! VerifyTurnstile::enabled() || $request->session()->get(self::RESET_PROOF, 0) > now()->timestamp;
    }

    private function body(Request $request): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        if (is_string($body['email'] ?? null)) {
            $body['email'] = Str::lower(trim($body['email']));
        }

        return $body;
    }

    private function codePage(string $view, array $data): Response
    {
        return response()->view($view, $data, 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "script-src 'self'; frame-src 'none'; form-action 'self'; base-uri 'self'",
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    private function loginDestination(Request $request): string
    {
        $intended = $request->session()->pull('url.intended');
        if ($request->user()->status !== AccountStatus::Active) {
            if ($request->user()->status === AccountStatus::Verification
                && in_array($intended, [route('verification.notice'), route('verification.notice', absolute: false)], true)) {
                return 'verification.notice';
            }

            return 'account.status';
        }
        if (! is_string($intended)) {
            return 'home';
        }

        $path = strcspn($intended, '?#');
        $destination = substr($intended, 0, $path);
        $routes = [
            'home' => null, 'dashboard' => null, 'calendar' => null, 'catalog.index' => null,
            'subscriptions.index' => null, 'subscriptions.create' => null, 'profile.edit' => null,
            'inbox.index' => null, 'inbox.settings' => null, 'expense-categories.index' => null,
            'admin.users.index' => 'manage-users', 'admin.services.index' => 'manage-catalog',
            'admin.permissions.index' => 'manage-ranks',
        ];
        foreach ($routes as $route => $permission) {
            if (in_array($destination, [route($route), route($route, absolute: false)], true)
                && ($permission === null || Gate::allows($permission))) {
                return $route;
            }
        }

        return 'home';
    }
}
