<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Services\AccessAudit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Coteja altas e incidencias con sus fuentes y con los permisos efectivos de cada acceso. */
class NovaAdminOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_and_failed_queue_job_change_only_the_intended_metrics(): void
    {
        $this->travelTo(now()->setDate(2027, 5, 25)->setTime(12, 0));
        $operator = $this->account(Rank::SysOp);
        Notification::fake();
        $this->signIn($operator)->get('/admin')->assertOk()->assertViewHas('metrics', fn ($metrics) =>
            $metrics['users']['value'] === 1 && $metrics['registrations']['value'] === 1
            && $metrics['pending']['value'] === 0 && $metrics['incidents']['value'] === 0);
        $this->post('/logout')->assertRedirect();
        $this->post('/register', [
            'name'=>'QA Overview Fixture', 'email'=>'overview@example.test', 'password'=>'Synthetic-QA-Passphrase-027!',
            'password_confirmation'=>'Synthetic-QA-Passphrase-027!',
        ])->assertRedirect('/login')->assertSessionHasNoErrors();

        $account = User::where('email', 'overview@example.test')->sole();
        $account->forceFill(['status'=>AccountStatus::Approval, 'email_verified_at'=>now()])->save();
        app(AccessAudit::class)->record($account, 'user.verify', 'user', $account->id, ['fixture'=>'QA-REDACTED-AUDIT']);
        DB::table('failed_jobs')->insert([
            'uuid'=>(string) Str::uuid(), 'connection'=>'database', 'queue'=>'default',
            'payload'=>'QA-REDACTED-PAYLOAD', 'exception'=>'QA-REDACTED-EXCEPTION', 'failed_at'=>now(),
        ]);

        $this->signIn($operator)->get('/admin')->assertOk()
            ->assertViewHas('metrics', function ($metrics): bool {
                $values = array_map(fn ($metric) => $metric['value'], $metrics);

                return $values === ['users'=>2,'registrations'=>2,'pending'=>1,'incidents'=>1]
                    && array_sum(array_column($metrics['incidents']['points'], 'current')) === 1
                    && last($metrics['users']['points'])['current'] === 2;
            })
            ->assertSee('Correo verificado')->assertSee(route('admin.users.index', ['status'=>'pending_approval']), false)
            ->assertDontSee('QA-REDACTED')->assertDontSee('overview@example.test');
        $this->get('/admin/users?status=pending_approval')->assertOk()->assertSee('overview@example.test');
        $this->travel(2)->days();
        $this->get('/admin?range=24h')->assertOk()->assertViewHas('metrics', fn ($metrics) => $metrics['incidents']['value'] === 0);
        $this->get('/admin?range=7d')->assertOk()->assertViewHas('metrics', fn ($metrics) => $metrics['incidents']['value'] === 1);
        $this->getJson('/admin?range=invalid')->assertUnprocessable()->assertJsonValidationErrors('range');
    }

    public function test_shortcuts_render_only_for_live_capabilities_and_routes_enforce_them(): void
    {
        $operator = $this->account(Rank::SysOp, 'en');
        $administrator = $this->account(Rank::Administrator);
        $moderator = $this->account(Rank::Moderator);
        $member = $this->account(Rank::User);
        $second = $this->account(Rank::User);
        $this->get('/admin')->assertRedirect('/login');
        foreach ([$member, $second] as $owner) {
            $this->signIn($owner);
            foreach (['/admin', '/admin/users', '/admin/catalog', '/admin/permissions'] as $path) {
                $this->get($path)->assertForbidden();
            }
            $this->patch('/admin/approval', ['policy'=>'registration', 'enabled'=>0])->assertForbidden();
        }

        $this->signIn($moderator)->get('/admin')->assertOk()->assertSee('data-dialog="adm-monitor"', false)
            ->assertDontSee('data-dialog="adm-settings"', false)->assertDontSee('class="adm-caption"><strong>Marcas', false);
        $this->get('/admin/users')->assertOk();
        $this->get('/admin/catalog')->assertForbidden();
        $this->get('/admin/permissions')->assertForbidden();
        $this->patch('/admin/approval', ['policy'=>'registration', 'enabled'=>0])->assertForbidden();

        $this->signIn($administrator)->get('/admin')->assertOk()->assertSee('data-dialog="adm-settings"', false);
        $this->get('/admin/catalog')->assertOk();
        $this->get('/admin/permissions')->assertForbidden();

        $this->signIn($operator)->get('/admin')->assertOk()->assertSee('Pending accounts')->assertSee('Quick links');
        $this->get('/admin/permissions')->assertOk();
        $revision = $this->get('/admin')->assertOk()->viewData('policyRevision');
        $this->patch('/admin/approval', [
            'policy'=>'registration', 'enabled'=>0, 'confirm'=>1, 'revision'=>$revision,
        ])->assertRedirect('/admin');
        $this->assertDatabaseHas('settings', ['key'=>'registration_open', 'value'=>'0']);
    }

    private function account(Rank $rank, string $locale = 'es'): User
    {
        return User::factory()->create(['rank'=>$rank, 'status'=>AccountStatus::Active,'locale'=>$locale]);
    }

    private function signIn(User $owner): static
    {
        return $this->actingAs($owner)->withSession(['auth_version'=>$owner->auth_version]);
    }
}
