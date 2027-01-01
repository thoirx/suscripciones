<?php

/* Nota de aprendizaje. Cambia la preferencia de idioma y limita la navegación a rutas del proyecto. */

namespace App\Http\Controllers;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LocaleController extends Controller
{
    private const FILTERS = [
        'home' => [],
        'login' => [],
        'register' => [],
        'password.request' => [],
        'password.reset' => [],
        'account.status' => [],
        'verification.notice' => [],
        'catalog.credits' => [],
        'catalog.trademarks' => [],
        'reference.index' => [],
        'dashboard' => ['horizon', 'currency', 'chart'],
        'calendar' => ['month', 'day', 'type', 'category', 'service', 'mode'],
        'catalog.index' => ['q', 'category', 'order', 'fresh', 'page'],
        'search.index' => ['q'],
        'subscriptions.index' => ['q', 'status', 'currency', 'category', 'cycle', 'month', 'view', 'sort', 'dir', 'page'],
        'subscriptions.create' => ['service'],
        'subscriptions.show' => [],
        'subscriptions.edit' => [],
        'expense-categories.index' => [],
        'profile.edit' => [],
        'profile.security' => [],
        'profile.budgets' => [],
        'analytics' => ['currency', 'horizon', 'chart', 'saving'],
        'inbox.index' => ['unread', 'status', 'type', 'page'],
        'inbox.settings' => ['page'],
        'admin.overview' => [],
        'admin.users.index' => ['q', 'status', 'rank', 'page'],
        'admin.services.index' => ['q', 'logo_status', 'category', 'visibility', 'pending', 'review', 'page'],
        'admin.services.edit' => [],
        'admin.permissions.index' => [],
        'admin.settings.index' => [],
        'admin.audit.index' => ['q', 'type', 'page'],
        'admin.operations.index' => [],
    ];

    private const ID_PARAMETERS = [
        'subscriptions.show' => 'subscription',
        'subscriptions.edit' => 'subscription',
        'admin.services.edit' => 'service',
    ];

    public static function returnFields(Request $request): array
    {
        $name = match ($request->route()?->getName()) {
            default => $request->route()?->getName(),
        };
        $name = isset(self::FILTERS[$name]) ? $name : 'home';
        $id = isset(self::ID_PARAMETERS[$name]) ? $request->route(self::ID_PARAMETERS[$name]) : null;

        return [
            'route' => $name,
            'id' => $id instanceof Model ? $id->getRouteKey() : $id,
            'filters' => self::filters($name, $request->query()),
        ];
    }

    public function __invoke(Request $request): RedirectResponse
    {
        $target = $this->returnUrl($request);
        try {
            $locale = $request->validate([
                'locale' => ['required', 'string', Rule::in(config('app.supported_locales'))],
            ])['locale'];
        } catch (ValidationException $exception) {
            throw $exception->redirectTo($target);
        }

        if ($user = $request->user()) {
            $user->forceFill(['locale' => $locale])->save();
            $request->session()->forget('locale');
        } else {
            $request->session()->put('locale', $locale);
        }

        return redirect()->to($target);
    }

    /** Si el cambio de idioma caducó, solo devuelve el GET conocido, sin filtros ni identificadores. */
    public static function expiredReturn(Request $request): string
    {
        $name = $request->request->all()['return_route'] ?? null;
        if (! is_string($name) || ! isset(self::FILTERS[$name]) || isset(self::ID_PARAMETERS[$name])) {
            $name = 'home';
        }

        return route($name, absolute: false);
    }

    private function returnUrl(Request $request): string
    {
        $name = $request->input('return_route');
        if (! is_string($name) || ! isset(self::FILTERS[$name])) {
            return route('home');
        }

        $params = [];
        if (isset(self::ID_PARAMETERS[$name])) {
            $id = $request->input('return_id');
            if (! is_string($id) || ! preg_match('/\A[1-9][0-9]{0,18}\z/D', $id)) {
                return route('home');
            }
            $params[self::ID_PARAMETERS[$name]] = $id;
        }
        $filters = $request->input('return_filters', []);

        return route($name, $params + self::filters($name, is_array($filters) ? $filters : []));
    }

    private static function filters(string $name, array $query): array
    {
        return array_filter(array_intersect_key($query, array_flip(self::FILTERS[$name])), static function ($value): bool {
            return is_string($value) && strlen($value) <= 480
                && ! preg_match('/[@\x00-\x1f\x7f]|%40|:\/\//i', $value);
        });
    }
}
