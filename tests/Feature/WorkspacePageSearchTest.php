<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AlertPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class WorkspacePageSearchTest extends TestCase
{
    use RefreshDatabase;

    public static function accounts(): iterable
    {
        foreach (['es', 'en'] as $locale) {
            yield "$locale titular" => [$locale, 'user', []];
            yield "$locale moderador" => [$locale, 'moderator', ['manage-users']];
            yield "$locale solo catálogo" => [$locale, 'administrator', ['manage-catalog']];
            yield "$locale SysOp" => [$locale, 'sysop', ['manage-users', 'manage-catalog', 'manage-ranks']];
        }
    }

    #[DataProvider('accounts')]
    public function test_pages_can_be_found_and_opened_by_label_and_effective_permission(
        string $locale,
        string $rank,
        array $permissions,
    ): void {
        if ($rank === 'administrator') {
            DB::table('role_permissions')->where('role_code', $rank)
                ->where('permission_code', '<>', 'manage-catalog')->delete();
        }

        $this->signIn($rank, $locale);

        $suggestions = $this->get(route('search.index'), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk();
        $pages = $suggestions->viewData('groups')['v2.pages'];
        $this->assertNotNull($pages->firstWhere('url', route('inbox.index')));

        foreach ([
            ['v2.inbox', 'inbox.index'],
            ['subscriptions.create', 'subscriptions.create'],
            ['fintech.credits', 'catalog.credits'],
            ['ui.overview', 'dashboard'],
            ['ui.subscriptions', 'subscriptions.index'],
            ['ui.calendar', 'calendar'],
            ['fintech.catalog', 'catalog.index'],
            ['v2.profile', 'profile.edit'],
            ['alerts.preferences', 'inbox.settings'],
            ['subscriptions.categories', 'expense-categories.index'],
            ['fintech.webhome', 'home'],
            ['fintech.panel', 'admin.overview', 'manage-users'],
            ['fintech.users', 'admin.users.index', 'manage-users'],
            ['fintech.brands', 'admin.services.index', 'manage-catalog'],
            ['v2.permissions', 'admin.permissions.index', 'manage-ranks'],
        ] as $page) {
            [$key, $destination] = $page;
            $ability = $page[2] ?? null;
            $label = __($key, locale: $locale);
            $url = route($destination);
            $allowed = $ability === null || in_array($ability, $permissions, true);

            foreach ([[], ['X-Requested-With' => 'XMLHttpRequest']] as $headers) {
                $response = $this->get(route('search.index', ['q' => $label]), $headers)->assertOk();
                $match = $response->viewData('groups')['v2.pages']->firstWhere('url', $url);
                if ($allowed) {
                    $this->assertSame($label, $match['title'] ?? null, $destination);
                    $response->assertSee('data-search-result href="'.$url.'"', false);
                } else {
                    $this->assertNull($match, $destination);
                }
            }

            $this->get($url)->assertStatus($allowed ? 200 : 403);
        }
    }

    public function test_notification_destinations_are_omitted_if_storage_is_unavailable(): void
    {
        $this->signIn('user', 'es');
        $this->partialMock(AlertPreferences::class)->shouldReceive('available')->andReturn(false);

        foreach (['v2.inbox' => 'inbox.index', 'alerts.preferences' => 'inbox.settings'] as $label => $destination) {
            $url = route($destination);
            $response = $this->get(route('search.index', ['q' => __($label)]))->assertOk();
            $this->assertNull($response->viewData('groups')['v2.pages']->firstWhere('url', $url));
            $this->get($url)->assertNotFound();
        }
    }

    private function signIn(string $rank, string $locale): void
    {
        $account = User::factory()->create(['status' => 'active', 'rank' => $rank, 'locale' => $locale]);
        $this->actingAs($account)->withSession(['auth_version' => $account->auth_version]);
    }
}
