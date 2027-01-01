<?php

namespace Tests\Feature;

use App\Enums\Rank;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Comprueba que los enlaces del shell y los permisos del servidor coinciden. */
class WorkspaceShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_shell_uses_effective_admin_permissions_and_opens_the_current_module(): void
    {
        $member = User::factory()->create(['status' => 'active', 'rank' => Rank::User, 'locale' => 'es']);
        $sysop = User::factory()->create(['status' => 'active', 'rank' => Rank::SysOp, 'locale' => 'en']);
        $this->actingAs($member)->withSession(['auth_version' => 0]);

        $dashboard = $this->get('/dashboard')->assertOk()->assertSee('Ayuda y atajos');
        foreach (['admin.overview', 'admin.users.index', 'admin.services.index', 'admin.permissions.index'] as $name) {
            $dashboard->assertDontSee('href="'.route($name).'"', false);
            $this->get(route($name))->assertForbidden();
        }

        $this->actingAs($sysop)->get('/admin/permissions')->assertOk()
            ->assertSee('id="z-extra"', false)->assertSee('data-active-module', false)
            ->assertSee('aria-label="Administration modules"', false)
            ->assertSee('href="'.route('admin.permissions.index').'"', false)
            ->assertSee('aria-current="page"', false);
        foreach (['admin.overview','admin.users.index','admin.services.index'] as $name) {
            $this->get(route($name))->assertOk();
        }
    }

    public function test_workspace_account_changes_language_and_logs_out_to_the_landing(): void
    {
        $member = User::factory()->create(['status' => 'active', 'locale' => 'es']);
        $this->actingAs($member)->withSession(['auth_version' => 0]);
        $this->get('/dashboard?horizon=3&currency=GBP')->assertOk()
            ->assertSee('id="site-locale"', false)
            ->assertSee('id="account-locale"', false)
            ->assertSee('id="logout" action="'.route('logout').'" method="POST"', false);

        $this->post('/locale', [
            'locale' => 'en',
            'return_route' => 'dashboard',
            'return_filters' => ['horizon' => '3', 'currency' => 'GBP'],
        ])->assertRedirect('/dashboard?horizon=3&currency=GBP');
        $this->assertSame('en', $member->fresh()->locale);
        $this->get('/dashboard')->assertOk()->assertSee('Help &amp; shortcuts', false);

        // Al salir se invalida la sesión. La preferencia queda guardada en la cuenta.
        $this->post('/logout')->assertRedirect('/');
        $this->assertGuest();
        $this->get('/dashboard')->assertRedirect('/login');
        $this->assertSame('en', $member->fresh()->locale);
    }
}
