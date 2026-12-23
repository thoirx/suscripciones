<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RankPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_grant_and_revoke_take_effect_on_an_existing_session_and_are_audited(): void
    {
        $sysop = $this->account('sysop');
        $admin = $this->account('administrator');
        $this->actingAs($admin)->withSession(['auth_version'=>0])->get('/admin/catalog')->assertOk();

        $this->actingAs($sysop)->get('/admin/permissions')->assertOk()->assertSee('Permisos por rango');
        $base = ['manage-users', 'suspend-users', 'approve-users', 'approval-policy'];
        $this->put('/admin/permissions/administrator', ['confirm'=>1, 'permissions'=>$base])
            ->assertRedirect('/admin/permissions');
        $this->actingAs($admin)->get('/admin/catalog')->assertForbidden();
        $this->assertSame(0, $admin->fresh()->auth_version);

        $this->actingAs($sysop)->put('/admin/permissions/administrator', [
            'confirm'=>1, 'permissions'=>[...$base, 'manage-catalog'],
        ])->assertRedirect('/admin/permissions');
        $this->actingAs($admin)->get('/admin/catalog')->assertOk();
        $this->assertSame(0, $admin->fresh()->auth_version);

        $entries = DB::table('audit_logs')->where('action','rank.permissions.update')->orderBy('id')->get();
        $this->assertCount(2, $entries);
        $this->assertSame($sysop->id, $entries[0]->actor_id);
        $this->assertSame('administrator', json_decode($entries[0]->changes, true)['rank']);
        $this->assertNotContains('manage-catalog', json_decode($entries[0]->changes, true)['to']);
        $this->assertContains('manage-catalog', json_decode($entries[1]->changes, true)['to']);
    }

    public function test_forbidden_changes_do_not_mutate_grants_or_disable_sysop(): void
    {
        $sysop = $this->account('sysop');
        $admin = $this->account('administrator');
        $snapshot = DB::table('role_permissions')->orderBy('role_code')->orderBy('permission_code')->get()->toArray();
        $this->actingAs($admin)->withSession(['auth_version'=>0])->put('/admin/permissions/administrator', [
            'confirm'=>1,'permissions'=>['manage-ranks'],
        ])->assertForbidden();
        $this->patch('/admin/users/'.$admin->id,['action'=>'rank','rank'=>'sysop'])->assertForbidden();
        $this->actingAs($sysop)->put('/admin/permissions/sysop', ['confirm'=>1])->assertForbidden();
        $this->put('/admin/permissions/premium', ['confirm'=>1,'permissions'=>['manage-catalog']])->assertForbidden();
        $this->put('/admin/permissions/moderator', ['confirm'=>1,'permissions'=>['manage-catalog']])->assertSessionHasErrors('permissions.0');
        $this->put('/admin/permissions/moderator', ['confirm'=>1,'permissions'=>['suspend-users']])->assertSessionHasErrors('permissions');
        $this->assertEquals($snapshot, DB::table('role_permissions')->orderBy('role_code')->orderBy('permission_code')->get()->toArray());
        $this->assertDatabaseMissing('audit_logs',['action'=>'rank.permissions.update']);
        $this->get('/admin/permissions')->assertOk();
    }

    public function test_registration_switch_is_restricted_audited_and_enforced(): void
    {
        $path = route('admin.approval');
        $close = ['policy'=>'registration', 'enabled'=>0];
        $this->actingAs($this->account('user'))->withSession(['auth_version'=>0])->patch($path, $close)->assertForbidden();
        $sysop = $this->account('sysop');
        $this->actingAs($sysop)->patch($path, $close)->assertRedirect(route('admin.overview'));
        $this->assertDatabaseHas('audit_logs', ['action'=>'registration.policy','actor_id'=>$sysop->id]);
        auth()->logout();
        $this->post('/register', [])->assertForbidden();
        $this->actingAs($sysop)->withSession(['auth_version'=>0])
            ->patch($path, ['policy'=>'registration','enabled'=>1])->assertRedirect(route('admin.overview'));
        auth()->logout();
        $this->post('/register', [])->assertSessionHasErrors('email');
    }

    private function account(string $rank): User
    {
        $account = User::factory()->create();
        $account->forceFill(['status'=>'active','rank'=>$rank])->save();

        return $account;
    }
}
