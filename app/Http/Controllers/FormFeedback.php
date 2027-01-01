<?php

/* Nota de aprendizaje. Relaciona cada operación con su formulario de retorno y preserva solo campos expresos. */

namespace App\Http\Controllers;

use App\Models\CatalogService;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class FormFeedback
{
    private const RETURNS = [
        'search.index' => ['search.index'],
        'calendar' => ['calendar'],
        'dashboard' => ['dashboard'],
        'catalog.index' => ['catalog.index'],
        'inbox.index' => ['inbox.index'],
        'subscriptions.index' => ['subscriptions.index'],
        'subscriptions.create' => ['subscriptions.create'],
        'admin.users.index' => ['admin.users.index'],
        'admin.audit.index' => ['admin.audit.index'],
        'admin.operations.request' => ['admin.operations.index'],
        'admin.settings.update' => ['admin.settings.index'],
        'admin.services.index' => ['admin.services.index'],
        'register.store' => ['register'],
        'login.store' => ['login'],
        'password.email' => ['password.request'],
        'password.update' => ['password.reset'],
        'verification.verify' => ['verification.notice'],
        'verification.send' => ['account.status'],
        'profile.update' => ['profile.edit'],
        'profile.password' => ['profile.security'],
        'profile.sessions.destroy' => ['profile.security'],
        'inbox.subscription.toggle' => ['inbox.settings'],
        'inbox.update' => ['inbox.index'],
        'inbox.read-all' => ['inbox.index'],
        'inbox.undo' => ['inbox.index'],
        'inbox.channel' => ['inbox.index'],
        'inbox.settings.save' => ['inbox.settings'],
        'telegram.start' => ['inbox.settings'],
        'telegram.confirm' => ['inbox.settings'],
        'telegram.revoke' => ['inbox.settings'],
        'telegram.test' => ['inbox.settings'],
        'inbox.subscription.save' => ['subscriptions.show', 'subscription'],
        'subscriptions.store' => ['subscriptions.create'],
        'subscriptions.update' => ['subscriptions.edit', 'subscription'],
        'subscriptions.change' => ['subscriptions.show', 'subscription'],
        'subscriptions.destroy' => ['subscriptions.show', 'subscription'],
        'expense-categories.store' => ['expense-categories.index'],
        'expense-categories.update' => ['expense-categories.index'],
        'expense-categories.destroy' => ['expense-categories.index'],
        'admin.approval' => ['admin.users.index'],
        'admin.users.update' => ['admin.users.index'],
        'admin.permissions.update' => ['admin.permissions.index'],
        'admin.permissions.matrix.update' => ['admin.permissions.index'],
        'admin.categories.store' => ['admin.services.index'],
        'admin.categories.update' => ['admin.services.index'],
        'admin.services.store' => ['admin.services.index'],
        'admin.services.update' => ['admin.services.edit', 'service'],
        'admin.services.category.update' => ['admin.services.edit', 'service'],
        'admin.services.visibility' => ['admin.services.index'],
        'admin.services.logos.upload' => ['admin.services.edit', 'service'],
        'admin.services.logos.approve' => ['admin.services.edit', 'service'],
        'admin.services.logos.reject' => ['admin.services.edit', 'service'],
        'admin.services.logos.restore' => ['admin.services.edit', 'service'],
        'admin.services.logos.withdraw' => ['admin.services.edit', 'service'],
        'admin.services.logos.batch' => ['admin.services.index'],
    ];

    private const IDENTITY_INPUT = [
        'register.store' => ['name' => 120, 'email' => 254],
        'login.store' => ['email' => 254],
        'password.email' => [],
        'password.update' => [],
        'verification.verify' => [],
        'verification.send' => [],
    ];

    private const CATEGORY_INPUT = ['slug' => 80, 'name_es' => 120, 'name_en' => 120, 'sort_order' => 5, 'active' => 1];

    private const SERVICE_INPUT = ['slug' => 80, 'name' => 160, 'catalog_category_id' => 20, 'active' => 1];

    private const SUBSCRIPTION_INPUT = [
        'name' => 160, 'plan' => 120, 'expense_category_id' => 20, 'catalog_service_id' => 20, 'from_picker' => 1,
        'amount' => 14, 'currency' => 3, 'start_date' => 10, 'anchor_date' => 10, 'trial_end_date' => 10, 'end_date' => 10,
        'frequency_unit' => 10, 'frequency_interval' => 3, 'auto_renew' => 1, 'first_payment_made' => 1,
        'renewal_override' => 10, 'renewal_choice' => 5, 'payment_label' => 120, 'url' => 500, 'notes' => 8000,
    ];

    private const INPUT = [
        'search.index' => ['q' => 120],
        'catalog.index' => ['q' => 120, 'category' => 80, 'order' => 7, 'fresh' => 1],
        'calendar' => ['month' => 7, 'day' => 10, 'type' => 12, 'category' => 80, 'service' => 80, 'mode' => 8],
        'dashboard' => ['horizon' => 10, 'currency' => 3],
        'subscriptions.index' => ['q' => 120, 'status' => 20, 'currency' => 3, 'category' => 20, 'sort' => 20, 'dir' => 4,
            'cycle' => 10, 'month' => 7, 'view' => 4],
        'subscriptions.create' => ['service' => 80],
        'admin.users.index' => ['q' => 120, 'status' => 20, 'rank' => 20, 'page' => 7],
        'admin.services.index' => ['q' => 120, 'category' => 80, 'logo_status' => 20],
        'profile.update' => ['name' => 120, 'email' => 254, 'currency' => 3, 'locale' => 2, 'timezone' => 100],
        'inbox.settings.save' => ['email' => 1, 'web' => 1, 'telegram' => 1, 'weekly' => 1, 'monthly' => 1, 'days' => 3],
        'inbox.subscription.save' => ['enabled' => 1, 'override_days' => 1, 'days' => 3],
        'subscriptions.store' => self::SUBSCRIPTION_INPUT,
        'subscriptions.update' => self::SUBSCRIPTION_INPUT,
        'subscriptions.change' => ['resume_date' => 10],
        'expense-categories.store' => ['name' => 120],
        'expense-categories.update' => ['name' => 120],
        'admin.categories.store' => self::CATEGORY_INPUT,
        'admin.categories.update' => self::CATEGORY_INPUT,
        'admin.services.store' => self::SERVICE_INPUT,
        'admin.services.update' => self::SERVICE_INPUT,
        'admin.services.logos.upload' => ['source' => 500, 'terms' => 500, 'attribution' => 240],
        'admin.services.logos.approve' => ['reference' => 240],
        'admin.services.logos.reject' => ['reference' => 240],
        'admin.services.logos.restore' => ['reference' => 240],
        'admin.services.logos.batch' => ['operation' => 10, 'reference' => 240],
    ];

    public static function validation(ValidationException $exception, Request $request): ?Response
    {
        if ($request->expectsJson() || $exception->response !== null) {
            return null;
        }

        if ($request->routeIs('locale.update') && $exception->redirectTo !== null) {
            // LocaleController already resolves its destination against a route allowlist.
            return redirect()->to($exception->redirectTo)->withErrors($exception->errors())->with('feedback_form', $request->route()->getName());
        }

        return isset(self::RETURNS[$request->route()?->getName()])
            ? self::reject($request, $exception->errors(),
                $request->routeIs('admin.users.update') ? $exception->redirectTo : null)
            : ErrorResponse::forStatus($request, 422);
    }

    public static function reject(Request $request, array $errors, ?string $destination = null): Response
    {
        if ($request->expectsJson()) {
            $response = response()->json(['message' => __('feedback.review'), 'errors' => $errors], 422);

            return self::identity($request) ? $response->header('Referrer-Policy', 'no-referrer') : $response;
        }

        $action = $request->route()->getName();
        [$target, $parameter] = array_pad(self::RETURNS[$action], 2, null);
        if ($action === 'admin.approval' && in_array(($request->request->all()['policy'] ?? null), ['registration', 'approval'], true)) {
            $target = 'admin.overview';
        }
        $arguments = $parameter === null ? [] : [$parameter => $request->route($parameter)];
        if ($action === 'admin.services.logos.batch' && $request->query('review') === '1') {
            $arguments['review'] = 1;
        }
        $input = self::retainedInput($request);
        if ($action === 'subscriptions.store' && ctype_digit($input['catalog_service_id'] ?? '')) {
            $slug = CatalogService::available()->whereKey($input['catalog_service_id'])->value('slug');
            if ($slug !== null) {
                $arguments['service'] = $slug;
            }
        }

        $response = ($destination === null ? to_route($target, $arguments) : redirect()->to($destination))
            ->withErrors($errors)->with('feedback_form', $action);
        if (self::identity($request)) {
            $response->header('Referrer-Policy', 'no-referrer');
        }
        if (! isset(self::IDENTITY_INPUT[$action])) {
            // La ficha rápida ya devuelve al editor completo. Enfoca allí la categoría rechazada.
            $formRoute = $action === 'admin.services.category.update' ? 'admin.services.update' : $action;
            $response->with('feedback_target', [
                'path' => route($formRoute, $request->route()->parameters(), absolute: false),
                'method' => $request->method(),
            ]);
        }

        return $input === [] ? $response : $response->withInput($input);
    }

    public static function retainedInput(Request $request): array
    {
        $action = $request->route()->getName();
        // Only HTML forms have a subsequent request that can consume old input.
        $body = $request->isMethodSafe() ? $request->query() : $request->request->all();
        $input = [];
        foreach (self::IDENTITY_INPUT[$action] ?? self::INPUT[$action] ?? [] as $field => $limit) {
            $value = $body[$field] ?? null;
            if (is_int($value)) {
                $value = (string) $value;
            }
            if (is_string($value) && mb_strlen($value) <= $limit) {
                $input[$field] = $value;
            }
            if ($field === 'days' && is_array($value) && array_is_list($value) && count($value) <= 16) {
                $input[$field] = array_values(array_filter($value, fn ($day) => is_string($day) && ctype_digit($day) && strlen($day) <= $limit));
            }
        }

        return $input;
    }

    public static function identity(Request $request): bool
    {
        return isset(self::IDENTITY_INPUT[$request->route()?->getName()])
            || $request->routeIs('register', 'login', 'password.*', 'verification.*', 'account.status');
    }
}
