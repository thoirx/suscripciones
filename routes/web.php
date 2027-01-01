<?php

/* Nota de aprendizaje. Asocia los POST de identidad a su cuota por IP. Las rutas de lectura solo presentan recursos. */

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\GlobalSettingsController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\IdentityController;
use App\Http\Controllers\InboxController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\ManageCatalogController;
use App\Http\Controllers\ManageUsersController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\OperationsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfileSessionController;
use App\Http\Controllers\RankPermissionsController;
use App\Http\Controllers\SubscriptionController;
use App\Http\Controllers\TelegramAlertsController;
use App\Http\Controllers\WorkspaceSearchController;
use App\Http\Middleware\CheckAccountSession;
use App\Http\Middleware\ReadCatalogPreviewSession;
use App\Http\Middleware\RequireActiveAccount;
use App\Http\Middleware\RequireFreshForm;
use App\Http\Middleware\SetLocale;
use App\Http\Middleware\IdentityThrottle;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

Route::get('/', HomeController::class)->middleware(CheckAccountSession::class)->name('home');
Route::get('/catalog/images/{service}', [ManageCatalogController::class, 'logo'])
    // Public, read-only media must not mutate browser session history or flash state.
    ->withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, PreventRequestForgery::class, SetLocale::class])
    ->name('catalog.logo');
Route::get('/catalog/credits', [CatalogController::class, 'credits'])->name('catalog.credits');
Route::view('/trademarks', 'public.trademarks')->name('catalog.trademarks');
Route::get('/catalog/licenses/{name}', [CatalogController::class, 'license'])
    ->whereIn('name', ['inter', 'manrope', 'lucide'])->name('catalog.license');
// La demo recibe un idioma acotado y carga únicamente una muestra de lectura.
Route::get('/demo/{language}', [HomeController::class, 'demo'])->whereIn('language', ['es', 'en'])
    ->withoutMiddleware([EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class,
        ShareErrorsFromSession::class, PreventRequestForgery::class, SetLocale::class])
    ->name('demo.show');
Route::post('/metrics/vitals', [MonitorController::class, 'vital'])
    ->middleware([RequireFreshForm::class, 'throttle:monitor-vitals'])->name('monitor.vitals');
Route::post('/locale', LocaleController::class)->middleware([RequireFreshForm::class, CheckAccountSession::class])->name('locale.update');
Route::post('/integrations/telegram', [TelegramAlertsController::class, 'webhook'])
    ->middleware('throttle:telegram-webhook')->name('telegram.webhook');

Route::middleware('guest')->group(function (): void {
    Route::get('/register', [IdentityController::class, 'publicForm'])->defaults('mode', 'register')->name('register');
    Route::post('/register', [IdentityController::class, 'register'])
        ->middleware([RequireFreshForm::class, IdentityThrottle::class.':register'])->name('register.store');
    Route::get('/login', [IdentityController::class, 'publicForm'])->defaults('mode', 'login')->name('login');
    Route::post('/login', [IdentityController::class, 'login'])->middleware(IdentityThrottle::class.':login')->name('login.store');
    Route::get('/forgot-password', [IdentityController::class, 'publicForm'])->defaults('mode', 'forgot')->name('password.request');
    Route::post('/forgot-password', [IdentityController::class, 'forgot'])
        ->middleware(IdentityThrottle::class.':reset-mail')->name('password.email');
    Route::get('/reset-password', [IdentityController::class, 'resetForm'])->name('password.reset');
    Route::post('/reset-password', [IdentityController::class, 'reset'])
        ->middleware(IdentityThrottle::class.':reset-code')->block()->name('password.update');
});

Route::middleware(['auth', CheckAccountSession::class])->group(function (): void {
    Route::post('/logout', [IdentityController::class, 'logout'])->name('logout');
    Route::get('/account/status', [IdentityController::class, 'status'])->name('account.status');
    Route::get('/verify-email', [IdentityController::class, 'status'])->name('verification.notice');
    Route::post('/verify-email', [IdentityController::class, 'verify'])
        ->middleware(IdentityThrottle::class.':verify-code')->name('verification.verify');
    Route::post('/verify-email/resend', [IdentityController::class, 'resend'])
        ->middleware(IdentityThrottle::class.':verify-mail')->name('verification.send');

    Route::middleware(RequireActiveAccount::class)->group(function (): void {
        Route::get('/reference', [HomeController::class, 'reference'])->middleware('can:manage-ranks')->name('reference.index');
        Route::get('/search', WorkspaceSearchController::class)->name('search.index');
        Route::get('/notifications', [InboxController::class, 'index'])->name('inbox.index');
        Route::patch('/notifications/read-all', [InboxController::class, 'readAll'])->block()->name('inbox.read-all');
        Route::patch('/notifications/undo', [InboxController::class, 'undo'])->block()->name('inbox.undo');
        Route::patch('/notifications/channel', [InboxController::class, 'channel'])->name('inbox.channel');
        Route::patch('/notifications/{delivery}', [InboxController::class, 'update'])->whereNumber('delivery')->block()->name('inbox.update');
        Route::get('/profile/alerts', [InboxController::class, 'settings'])->name('inbox.settings');
        Route::put('/profile/alerts', [InboxController::class, 'saveSettings'])->name('inbox.settings.save');
        Route::patch('/profile/alerts/subscriptions/{subscription}', [InboxController::class, 'toggleSubscription'])
            ->name('inbox.subscription.toggle');
        Route::post('/profile/alerts/telegram', [TelegramAlertsController::class, 'start'])->middleware('throttle:telegram-start')->name('telegram.start');
        Route::post('/profile/alerts/telegram/confirm', [TelegramAlertsController::class, 'confirm'])->middleware('throttle:telegram-confirm')->name('telegram.confirm');
        Route::delete('/profile/alerts/telegram', [TelegramAlertsController::class, 'revoke'])->name('telegram.revoke');
        Route::post('/profile/alerts/telegram/test', [TelegramAlertsController::class, 'test'])->middleware('throttle:telegram-test')->name('telegram.test');
        Route::put('/subscriptions/{subscription}/alerts', [InboxController::class, 'saveSubscription'])->name('inbox.subscription.save');
        Route::get('/dashboard', DashboardController::class)->name('dashboard');
        Route::get('/dashboard/export', [DashboardController::class, 'export'])->name('dashboard.export');
        Route::get('/analytics', AnalyticsController::class)->name('analytics');
        Route::get('/profile/budgets', [BudgetController::class, 'profile'])->name('profile.budgets');
        Route::put('/budgets', [BudgetController::class, 'update'])->name('budgets.update');
        Route::get('/calendar', CalendarController::class)->name('calendar');
        Route::patch('/subscriptions/{subscription}/state', [SubscriptionController::class, 'change'])->name('subscriptions.change');
        Route::get('/subscriptions/export', [SubscriptionController::class, 'export'])->name('subscriptions.export');
        Route::resource('subscriptions', SubscriptionController::class);
        Route::resource('expense-categories', ExpenseCategoryController::class)->only('index', 'store', 'update', 'destroy');
        Route::get('/catalog', [CatalogController::class, 'index'])->name('catalog.index');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::get('/profile/security', [ProfileSessionController::class, 'index'])->name('profile.security');
        Route::delete('/profile/sessions', [ProfileSessionController::class, 'destroy'])
            ->middleware('throttle:10,1')->name('profile.sessions.destroy');
        Route::post('/profile/preferences/reset', [ProfileController::class, 'restorePreferences'])->name('profile.preferences.reset');
        Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'password'])->name('profile.password');
        Route::middleware('can:manage-catalog')->prefix('admin/catalog')->name('admin.')->group(function (): void {
            Route::get('/', [ManageCatalogController::class, 'index'])->name('services.index');
            Route::patch('/logos/local-visibility', [ManageCatalogController::class, 'visibility'])->name('services.visibility');
            Route::post('/logos/selection', [ManageCatalogController::class, 'batch'])->name('services.logos.batch');
            Route::post('/categories', [ManageCatalogController::class, 'category'])->name('categories.store');
            Route::patch('/categories/{category}', [ManageCatalogController::class, 'category'])->name('categories.update');
            Route::post('/services', [ManageCatalogController::class, 'save'])->name('services.store');
            Route::get('/services/{service}', [ManageCatalogController::class, 'edit'])->name('services.edit');
            Route::patch('/services/{service}', [ManageCatalogController::class, 'save'])->name('services.update');
            Route::patch('/services/{service}/category', [ManageCatalogController::class, 'updateCategory'])
                ->name('services.category.update');
            Route::post('/services/{service}/logos', [ManageCatalogController::class, 'upload'])->name('services.logos.upload');
            Route::get('/services/{service}/logos/{logo}', [ManageCatalogController::class, 'preview'])
                ->withoutMiddleware(StartSession::class)->middleware(ReadCatalogPreviewSession::class)
                ->name('services.logos.preview');
            Route::post('/services/{service}/logos/{logo}/approval', [ManageCatalogController::class, 'approve'])->name('services.logos.approve');
            Route::post('/services/{service}/logos/{logo}/rejection', [ManageCatalogController::class, 'reject'])->name('services.logos.reject');
            Route::post('/services/{service}/logos/{logo}/restoration', [ManageCatalogController::class, 'restore'])->name('services.logos.restore');
            Route::delete('/services/{service}/logo', [ManageCatalogController::class, 'withdraw'])->name('services.logos.withdraw');
        });

        Route::get('/admin/monitor', [MonitorController::class, 'show'])
            ->middleware('can:view-monitor')->name('admin.monitor.index');
        Route::get('/admin/monitor/metrics', [MonitorController::class, 'index'])
            ->middleware('can:view-monitor')->name('admin.monitor.metrics');

        Route::middleware('can:operate-jobs')->prefix('admin/operations')->name('admin.operations.')->group(function (): void {
            Route::get('/', [OperationsController::class, 'index'])->name('index');
            Route::post('/{operation}', [OperationsController::class, 'requestJob'])
                ->whereIn('operation', ['cycle','retry-email'])->middleware(RequireFreshForm::class)->name('request');
        });

        Route::middleware('can:view-audit')->prefix('admin/audit')->name('admin.audit.')->group(function (): void {
            Route::get('/', [AuditLogController::class, 'index'])->name('index');
            Route::get('/export', [AuditLogController::class, 'export'])->name('export');
        });

        Route::middleware('can:manage-global-settings')->prefix('admin/settings')->name('admin.settings.')->group(function (): void {
            Route::get('/', [GlobalSettingsController::class, 'index'])->name('index');
            Route::put('/', [GlobalSettingsController::class, 'update'])->name('update');
        });

        Route::middleware('can:manage-ranks')->prefix('admin')->name('admin.')->group(function (): void {
            Route::get('/permissions', [RankPermissionsController::class, 'index'])->name('permissions.index');
            Route::put('/permissions', [RankPermissionsController::class, 'updateMatrix'])->name('permissions.matrix.update');
            Route::put('/permissions/{rank}', [RankPermissionsController::class, 'update'])->name('permissions.update');
        });

        Route::middleware('can:manage-users')->prefix('admin')->name('admin.')->group(function (): void {
            Route::get('/', [ManageUsersController::class, 'overview'])->name('overview');
            Route::get('/users', [ManageUsersController::class, 'index'])->name('users.index');
            Route::patch('/users/{user}', [ManageUsersController::class, 'update'])->name('users.update');
            Route::patch('/approval', [ManageUsersController::class, 'approval'])->middleware('can:approval-policy')->name('approval');
        });
    });
});
