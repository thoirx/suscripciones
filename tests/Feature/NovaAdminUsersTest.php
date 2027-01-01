<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\Rank;
use App\Models\User;
use App\Notifications\AccountApproved;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Coteja el listado y el efecto autorizado de cada confirmación sin datos de cuentas reales. */
class NovaAdminUsersTest extends TestCase
{
    use RefreshDatabase;

    public function test_combines_literal_search_status_and_rank_with_stable_pages(): void
    {
        $actor = $this->user(Rank::SysOp);
        $matching = User::factory()->count(23)->create([
            'name'=>'QA Batch %_', 'rank'=>Rank::Premium, 'status'=>AccountStatus::Active,
        ])->pluck('id')->all();
        User::factory()->create(['name'=>'QA Batch xx','rank'=>Rank::Premium,'status'=>AccountStatus::Active]);
        User::factory()->create(['name'=>'QA Batch %_','rank'=>Rank::User,'status'=>AccountStatus::Active]);
        User::factory()->create(['name'=>'QA Batch %_','rank'=>Rank::Premium,'status'=>AccountStatus::Suspended]);
        $this->as($actor);
        $filter = ['q'=>'qa batch %_', 'status'=>'active', 'rank'=>'premium'];
        foreach ([1, 2, 3] as $page) {
            $this->get(route('admin.users.index', $filter + ['page'=>$page]))->assertOk()
                ->assertViewHas('accounts', fn ($accounts) => $accounts->total() === 23
                    && $accounts->getCollection()->pluck('id')->all() === array_slice($matching, ($page - 1) * 10, 10))
                ->assertViewHas('filters', fn ($state) => $state['rank'] === 'premium' && $state['q'] === 'qa batch %_');
        }
        $this->get(route('admin.users.index', $filter + ['page'=>4]))
            ->assertRedirect(route('admin.users.index', ['page'=>3,'status'=>'active','rank'=>'premium','q'=>'qa batch %_']));
        $this->getJson(route('admin.users.index', ['rank'=>'owner']))->assertUnprocessable()->assertJsonValidationErrors('rank');
        $this->get(route('admin.users.index', ['q'=>'QA NoSuchFixture']))->assertOk()->assertSee(__('admin_users.no_results'));
    }

    public function test_only_successful_confirmations_record_transitions_and_increment_the_target_version(): void
    {
        Notification::fake();
        $sysop = $this->user(Rank::SysOp);
        $admin = $this->user(Rank::Administrator);
        $moderator = $this->user(Rank::Moderator);
        $target = $this->user(Rank::User, AccountStatus::Approval);
        $untouched = $this->user(Rank::User);
        $before = hash('sha256', serialize($untouched->fresh()->getAttributes()));
        $this->assertDatabaseCount('audit_logs', 0);
        $this->as($untouched)->get('/admin/users')->assertForbidden();
        $this->patch('/admin/users/'.$target->id, ['expected_version'=>$target->auth_version, 'action'=>'approve'])->assertForbidden();
        $this->as($moderator)->get('/admin/users')->assertOk()
            ->assertDontSee('value="approve"', false);
        $this->patch('/admin/users/'.$target->id, ['expected_version'=>$target->auth_version, 'action'=>'approve'])->assertForbidden();
        $this->patch('/admin/users/'.$target->id, ['expected_version'=>$target->auth_version, 'action'=>'rank','rank'=>'premium'])->assertForbidden();
        $this->patch('/admin/users/'.$admin->id, ['expected_version'=>$admin->auth_version, 'action'=>'suspend'])->assertForbidden();
        $this->assertDatabaseCount('audit_logs', 0);

        $this->as($admin)->get('/admin/users?status=pending_approval')->assertOk()
            ->assertSee('value="approve"', false)->assertSee('name="expected_version" value="0"', false);
        $this->patch('/admin/users/'.$target->id.'?status=pending_approval', ['action'=>'approve','expected_version'=>0])
            ->assertRedirect('/admin/users?status=pending_approval');
        $this->assertNotNull($target->fresh()->approved_at);
        Notification::assertSentToTimes($target, AccountApproved::class, 1);

        $this->patchJson('/admin/users/'.$target->id, ['action'=>'suspend','expected_version'=>0])
            ->assertUnprocessable()->assertJsonValidationErrors('action');
        $this->assertDatabaseCount('audit_logs', 1);
        $this->patch('/admin/users/'.$target->id, ['action'=>'suspend','expected_version'=>1])->assertRedirect('/admin/users');
        $this->assertSame(AccountStatus::Suspended, $target->fresh()->status);

        $this->as($moderator)->patch('/admin/users/'.$target->id, ['action'=>'restore','expected_version'=>2])
            ->assertRedirect('/admin/users');
        $this->assertSame(AccountStatus::Active, $target->fresh()->status);
        $this->as($sysop)->patch('/admin/users/'.$target->id, ['action'=>'rank','rank'=>'premium','expected_version'=>3])
            ->assertRedirect('/admin/users');
        $this->assertDatabaseHas('users', ['id'=>$target->id,'rank'=>'premium','status'=>'active','auth_version'=>4]);
        $this->assertSame($before, hash('sha256', serialize($untouched->fresh()->getAttributes())));
        $events = DB::table('audit_logs')->orderBy('id')->get(['actor_id','action','target_id','changes']);
        $this->assertSame(['user.approve','user.suspend','user.restore','user.rank'], $events->pluck('action')->all());
        $this->assertSame([$admin->id,$admin->id,$moderator->id,$sysop->id], $events->pluck('actor_id')->all());
        $this->assertSame(array_fill(0,4,$target->id), $events->pluck('target_id')->all());
        $this->assertSame(
            ['from'=>['status'=>'active','rank'=>'user'],'to'=>['status'=>'active','rank'=>'premium']],
            json_decode($events->last()->changes,true),
        );
    }

    public function test_sysop_peer_changes_preserve_an_active_sysop_and_never_grant_self_management(): void
    {
        $actor = $this->user(Rank::SysOp);
        $peer = $this->user(Rank::SysOp);
        $administrator = $this->user(Rank::Administrator);
        $this->as($actor)->patch('/admin/users/'.$actor->id, ['expected_version'=>$actor->auth_version, 'action'=>'rank','rank'=>'administrator'])->assertForbidden();
        $this->patch('/admin/users/'.$peer->id, ['action'=>'rank','rank'=>'administrator','expected_version'=>0])
            ->assertRedirect('/admin/users');
        $this->as($peer->fresh())->patch('/admin/users/'.$actor->id, ['expected_version'=>$actor->auth_version, 'action'=>'suspend'])->assertForbidden();
        $this->as($administrator)->patch('/admin/users/'.$administrator->id, ['expected_version'=>$administrator->auth_version, 'action'=>'rank','rank'=>'sysop'])->assertForbidden();
        $this->assertSame(1, User::query()->where('rank',Rank::SysOp)->where('status',AccountStatus::Active)->count());
        $this->assertDatabaseCount('audit_logs', 1);
    }

    private function user(Rank $rank, AccountStatus $status = AccountStatus::Active): User
    {
        return User::factory()->create(['rank'=>$rank,'status'=>$status]);
    }

    private function as(User $user): static
    {
        return $this->actingAs($user)->withSession(['auth_version'=>$user->auth_version]);
    }
}
