<?php

/* Nota de aprendizaje. Coordina alta, acceso, emisiones y canjes. Delega cuotas al servicio y recibe códigos por POST. */

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\AccessAudit;
use App\Services\AccountCodes;
use App\Services\GlobalSettings;
use App\Services\IdentityLimits;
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
    // Huellas de los atributos de estilo fijos de brand-orbit, catalog-mark y brand-logo.
    // Mantienen la geometría aprobada sin autorizar estilos en línea arbitrarios.
    private const IDENTITY_STYLE_HASHES = [
        '9Sqk/oOAK4ms3GnlmlwgrvOb8gvaLeXrTfrE60fZFz4=', '+Kw4YfI+K0QifweQEirY8P2Faq9mcgvV5ytmeMdMlkM=',
        'Tpu8jc44VpKSbQspwpMoHmTfqA7gG46SYhqLa0vdvb8=', '1YU1MpjIgi+zvgLa8tQHYtO2g6Rzt4yC5bdXqXcLuPQ=',
        'S9LSK5vz+FOoHrFW9vl66eDS6VFhD+MHhI4zIfuRTVw=', 'DaROCc43ddNwssrLLmxCCSI7qWLQn28NnQGjpKR5uSQ=',
        'XFrKCzTgzNegswzy5ZH3tuaICP07SBo80/NiG8qVZ6k=', 'GYiSyWllR0AkYkMzZc2iUXw72A9NaGoFB1bUg9w8xcU=',
        'Y/JVIvfExTBdvIVUuP2kAFbMFw9SsuwZeVc0UjCPn+k=', 't0kB+kY+gNM/RxbK6aoetYqcXR564PkEKne+GY09GfA=',
        'IrQp45dr9iyWf7yORVW9Y9MNCK07NHN4eaT54q305qs=', 'km22QdC4Lv73C5b4IaOCfzx/WKdFvbkc/aOgh6g9g8o=',
        'sNztQT/sifsrc0Scd5A8wnRUM2vrh9vBpA4LKUq4D+U=', 'IPZFcRfcDGhBAgACIr+uoWM1nnEKcOt/hWP0bTlsUeY=',
        'T6AAKdWxO6p6GZVyzGAJDSLhOoPuuoZ6LlqMX153CvM=', 'RDBBRk0ImKLrxhBFFgvgiifiqenVYvHS8h4I6W1tndk=',
    ];

    /** El modo lo fija la ruta GET. La consulta del navegador queda fuera de esta decisión. */
    public function publicForm(string $mode): Response
    {
        return $this->identityPage('auth.form', ['mode' => $mode]);
    }

    public function register(Request $request, ManageAccountAccess $access, IdentityLimits $limits): RedirectResponse
    {
        abort_unless(ManageAccountAccess::registrationOpen(), 403);
        $input = $this->body($request);
        // Los errores en otros campos no conceden intentos extra al mismo correo válido.
        $email = Validator::make($input, ['email' => ['required', 'email:rfc', 'max:254']]);
        if ($email->passes()) {
            $limits->registration($email->validated()['email']);
        }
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
                // Solo el alta nueva hereda la zona y el idioma. La elección de la sesión tiene prioridad.
                $user->forceFill(GlobalSettings::identityDefaults());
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

    public function login(Request $request, AccessAudit $audit, IdentityLimits $limits): HttpResponse
    {
        $data = Validator::make($this->body($request), ['email' => ['required', 'email:rfc', 'max:254'],
            'password' => ['required', 'string', 'max:72']])->validate();
        $guard = Auth::guard();
        // El proveedor resuelve la igualdad según la colación efectiva. La cuota sigue al titular.
        $owner = $guard->getProvider()->retrieveByCredentials(['email' => $data['email']]);
        $key = $owner === null ? 'email:'.$data['email'] : 'account:'.$owner->getAuthIdentifier();
        // Limitar la segunda consulta a esa misma identidad, incluso si el correo cambia entretanto.
        // Una clave primaria nula asegura que una identidad ausente no se autentique con otro cupo.
        $credentials = $data + [($owner ?? new User)->getAuthIdentifierName() => $owner?->getAuthIdentifier()];
        $signedIn = $limits->password($key, function () use ($guard, $credentials): array {
            $validPassword = false;
            // La guardia conserva su temporización, el rehash y los eventos de autenticación.
            $signedIn = $guard->attemptWhen($credentials, function (User $user) use (&$validPassword): bool {
                $validPassword = true;

                return ! $user->status->restricted();
            });

            return [$signedIn, $validPassword];
        });
        if (! $signedIn) {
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

    public function resend(Request $request, AccountCodes $codes): RedirectResponse
    {
        if ($request->user()->status === AccountStatus::Verification) {
            $codes->send($request->user(), AccountCodes::VERIFY, interactive: true);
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

    public function resetForm(): Response
    {
        // El enlace genérico solo muestra el formulario. El canje exige POST y CSRF.
        return $this->codePage('auth.form', ['mode' => 'reset']);
    }

    public function reset(Request $request, AccountCodes $codes, Timebox $timebox): HttpResponse
    {
        $input = Validator::make($this->body($request), [
            'email' => ['required', 'email:rfc', 'max:254'],
            'account_code' => ['required', 'string', 'regex:'.AccountCodes::FORMAT],
            'password' => ['required', 'max:72', PasswordRule::min(12)],
            'password_confirmation' => ['required', 'string', 'same:password'],
        ]);
        if ($input->fails()) {
            return FormFeedback::reject($request, $input->errors()->toArray());
        }
        $data = $input->validated();
        $reset = $timebox->call(fn () => $codes->reset($data['email'], $data['account_code'], $data['password']), 200_000);

        return $reset
            ? to_route('login')->with('status', __('account.password_changed'))
            : FormFeedback::reject($request, ['account_code' => [__('account.invalid_code')]]);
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
        return $this->identityPage($view, $data, [
            'Cache-Control' => 'private, no-store',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }

    /** La política HTTP también controla quién puede enmarcar estas pantallas. */
    private function identityPage(string $view, array $data, array $headers = []): Response
    {
        $styleHashes = implode(' ', array_map(fn (string $hash) => "'sha256-$hash'", self::IDENTITY_STYLE_HASHES));

        return response()->view($view, $data, 200, $headers + [
            'Content-Security-Policy' => "default-src 'self'; script-src 'self'; style-src 'self'; style-src-attr 'unsafe-hashes' $styleHashes; frame-src 'none'; frame-ancestors 'none'; form-action 'self'; base-uri 'self'; object-src 'none'",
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
            'admin.audit.index' => 'view-audit',
            'admin.operations.index' => 'operate-jobs',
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
