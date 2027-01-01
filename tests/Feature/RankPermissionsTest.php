<?php

namespace Tests\Feature;

use App\Enums\Rank;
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

        $revision = $this->actingAs($sysop)->get('/admin/permissions')->assertOk()
            ->assertSee('Permisos por rango')->viewData('revision');
        $base = ['manage-users', 'suspend-users', 'approve-users', 'approval-policy'];
        $this->put('/admin/permissions/administrator', ['confirm'=>1, 'revision'=>$revision, 'permissions'=>$base])
            ->assertRedirect('/admin/permissions');
        $this->actingAs($admin)->get('/admin/catalog')->assertForbidden();
        $this->assertSame(0, $admin->fresh()->auth_version);

        $revision = $this->actingAs($sysop)->get('/admin/permissions')->assertOk()->viewData('revision');
        $this->put('/admin/permissions/administrator', [
            'confirm'=>1, 'revision'=>$revision, 'permissions'=>[...$base, 'manage-catalog'],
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
        $this->patch('/admin/users/'.$admin->id,['expected_version'=>$admin->auth_version, 'action'=>'rank','rank'=>'sysop'])->assertForbidden();
        $this->actingAs($sysop)->put('/admin/permissions/sysop', ['confirm'=>1])->assertForbidden();
        $this->put('/admin/permissions/premium', ['confirm'=>1,'permissions'=>['manage-catalog']])->assertForbidden();
        $revision = $this->get('/admin/permissions')->assertOk()->viewData('revision');
        $this->put('/admin/permissions/moderator', ['confirm'=>1,'revision'=>$revision,'permissions'=>['manage-catalog']])
            ->assertSessionHasErrors('permissions.0');
        $this->put('/admin/permissions/moderator', ['confirm'=>1,'revision'=>$revision,'permissions'=>['suspend-users']])
            ->assertSessionHasErrors('permissions');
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
        $revision = $this->actingAs($sysop)->get('/admin')->assertOk()->viewData('policyRevision');
        $this->patch($path, $close + ['confirm'=>1, 'revision'=>$revision])->assertRedirect(route('admin.overview'));
        $this->assertDatabaseHas('audit_logs', ['action'=>'registration.policy','actor_id'=>$sysop->id]);
        auth()->logout();
        $this->post('/register', [])->assertForbidden();
        $revision = $this->actingAs($sysop)->withSession(['auth_version'=>0])->get('/admin')->assertOk()->viewData('policyRevision');
        $this->patch($path, ['policy'=>'registration','enabled'=>1,'confirm'=>1,'revision'=>$revision])
            ->assertRedirect(route('admin.overview'));
        auth()->logout();
        $this->post('/register', [])->assertSessionHasErrors('email');
    }

    /** La matriz se guarda junta y las sesiones abiertas consultan la concesión vigente. */
    public function test_matrix_applies_confirmed_grants_and_rejects_an_older_review(): void
    {
        $sysop = $this->account('sysop');
        $administrator = $this->account('administrator');
        $moderator = $this->account('moderator');
        $this->actingAs($administrator)->withSession(['auth_version'=>0])->get('/admin/catalog')->assertOk();
        $this->actingAs($moderator)->get('/admin/users')->assertOk();

        $page = $this->actingAs($sysop)->get('/admin/permissions')->assertOk()->assertSee('Matriz de acceso')->assertSee('Premium');
        $revision = $page->viewData('revision');
        $request = ['revision'=>$revision,'permissions'=>[
            'moderator'=>['manage-users'],
            'administrator'=>['manage-users','suspend-users','approve-users','approval-policy'],
        ]];
        $this->put('/admin/permissions', $request)->assertSessionHasErrors('confirm');
        $this->assertDatabaseMissing('audit_logs',['action'=>'rank.permissions.update']);
        $this->put('/admin/permissions', $request + ['confirm'=>1])->assertRedirect('/admin/permissions');
        $this->actingAs($administrator)->get('/admin/catalog')->assertForbidden();
        $this->actingAs($moderator)->get('/admin/users')->assertOk();
        $this->assertSame(0,$administrator->fresh()->auth_version);

        $this->actingAs($sysop)->put('/admin/permissions', [
            'revision'=>$revision, 'confirm'=>1,
            'permissions'=>['moderator'=>Rank::Moderator->permissions(),'administrator'=>Rank::Administrator->permissions()],
        ])->assertSessionHasErrors(['permissions'=>__('admin_permissions.stale')]);
        $this->assertDatabaseMissing('role_permissions',['role_code'=>'administrator','permission_code'=>'manage-catalog']);
        $this->assertDatabaseHas('role_permissions',['role_code'=>'sysop','permission_code'=>'manage-ranks']);
        $entries = DB::table('audit_logs')->where('action','rank.permissions.update')->orderBy('id')->get();
        $this->assertCount(2,$entries);
        $this->assertSame([$sysop->id,$sysop->id],$entries->map(fn (object $event): int => (int) $event->actor_id)->all());
        $this->assertSame(['manage-users'],json_decode($entries[0]->changes,true,flags: JSON_THROW_ON_ERROR)['to']);
    }

    /** Un rechazo en cualquiera de las columnas revierte toda la matriz y su auditoría. */
    public function test_matrix_rejects_unavailable_columns_and_rolls_back_invalid_dependencies(): void
    {
        $sysop = $this->account('sysop');
        $administrator = $this->account('administrator');
        $this->actingAs($sysop)->withSession(['auth_version'=>0]);
        $revision = $this->get('/admin/permissions')->assertOk()->viewData('revision');
        $base = ['confirm'=>1,'revision'=>$revision];

        $this->put('/admin/permissions',$base + ['permissions'=>['sysop'=>[]]])->assertSessionHasErrors('permissions');
        $this->put('/admin/permissions',$base + ['permissions'=>[
            'moderator'=>['manage-users'], 'administrator'=>['approve-users'],
        ]])->assertSessionHasErrors(['permissions'=>__('account.permissions_dependency')]);
        $this->assertDatabaseHas('role_permissions',['role_code'=>'moderator','permission_code'=>'suspend-users']);
        $this->assertDatabaseHas('role_permissions',['role_code'=>'administrator','permission_code'=>'manage-catalog']);
        $this->assertDatabaseMissing('audit_logs',['action'=>'rank.permissions.update']);

        $this->actingAs($administrator)->get('/admin/permissions')->assertForbidden();
        $this->put('/admin/permissions',$base)->assertForbidden();
        $this->assertDatabaseMissing('audit_logs',['action'=>'rank.permissions.update']);
    }

    /** La cuenta SysOp verificada conserva la entrada administrativa al modificar las concesiones inferiores. */
    public function test_last_verified_sysop_keeps_management_after_permissions_are_removed_from_other_ranks(): void
    {
        $sysop = $this->account('sysop');
        $unverified = $this->account('sysop');
        $unverified->forceFill(['email_verified_at'=>null])->save();
        $this->actingAs($sysop)->withSession(['auth_version'=>0]);
        $revision = $this->get('/admin/permissions')->assertOk()->viewData('revision');
        $this->put('/admin/permissions',['confirm'=>1,'revision'=>$revision])->assertRedirect('/admin/permissions');
        $this->get('/admin/permissions')->assertOk();
        $this->get('/admin/users')->assertOk();

        // Cambiar el correo retiraría temporalmente la verificación de la única cuenta que puede gestionar.
        $this->patch('/profile',[
            'name'=>$sysop->name,'email'=>'qa-last-sysop@example.test','current_password'=>'password',
            'currency'=>'EUR','timezone'=>'UTC',
        ])->assertSessionHasErrors(['action'=>__('account.last_sysop')]);
        $this->assertTrue($sysop->fresh()->hasVerifiedEmail());
        $this->assertSame($sysop->email,$sysop->fresh()->email);
        $this->get('/admin/permissions')->assertOk();
    }

    /** Ambos guardados deben comparar la revisión consultada, aunque la otra entrada haya cambiado el estado. */
    public function test_both_permission_writers_require_the_current_review(): void
    {
        $first = $this->account('sysop');
        $second = $this->account('sysop');
        $administrator = $this->account('administrator');
        $matrix = '/admin/permissions';
        $byRank = $matrix.'/administrator';
        $this->actingAs($administrator)->withSession(['auth_version'=>0])->get('/admin/catalog')->assertOk();

        $old = $this->actingAs($first)->get($matrix)->assertOk()->viewData('revision');
        $this->assertSame($old,$this->actingAs($second)->get($matrix)->assertOk()->viewData('revision'));
        $standard = Rank::Administrator->permissions();
        $reduced = array_values(array_diff($standard,['manage-catalog']));
        $this->put($matrix, ['confirm'=>1,'revision'=>$old,'permissions'=>[
            'moderator'=>Rank::Moderator->permissions(),'administrator'=>$reduced,
        ]])->assertRedirect($matrix);
        $this->actingAs($administrator)->get('/admin/catalog')->assertForbidden();

        $this->actingAs($first)->put($byRank, ['confirm'=>1,'permissions'=>$standard])
            ->assertRedirect($matrix)->assertSessionHasErrors(['revision'=>__('admin_permissions.revision_required')]);
        $this->putJson($byRank.'?revision='.$old, ['confirm'=>1,'permissions'=>$standard])
            ->assertUnprocessable()->assertJsonValidationErrors(['revision']);
        $this->put($byRank, ['confirm'=>1,'revision'=>$old,'permissions'=>$standard])
            ->assertRedirect($matrix)->assertSessionHasErrors(['permissions'=>__('admin_permissions.stale')]);
        $this->put($matrix, ['confirm'=>1,'permissions'=>['administrator'=>$standard]])
            ->assertRedirect($matrix)->assertSessionHasErrors('revision');
        $this->assertDatabaseMissing('role_permissions',['role_code'=>'administrator','permission_code'=>'manage-catalog']);
        $events = DB::table('audit_logs')->where('action','rank.permissions.update')->orderBy('id');
        $this->assertSame(1,(clone $events)->count());
        $this->actingAs($administrator)->get('/admin/catalog')->assertForbidden();

        $fresh = $this->actingAs($first)->get($matrix)->assertOk()->viewData('revision');
        $this->assertNotSame($old,$fresh);
        $this->put($byRank, ['confirm'=>1,'revision'=>$fresh,'permissions'=>$standard])->assertRedirect($matrix);
        $this->actingAs($second)->put($matrix, ['confirm'=>1,'revision'=>$fresh,'permissions'=>[
            'moderator'=>Rank::Moderator->permissions(),'administrator'=>$reduced,
        ]])->assertRedirect($matrix)->assertSessionHasErrors(['permissions'=>__('admin_permissions.stale')]);
        $this->actingAs($administrator)->get('/admin/catalog')->assertOk();

        $audit = $events->get();
        $this->assertCount(2,$audit);
        $this->assertSame([$second->id,$first->id],$audit->map(fn (object $row): int => (int) $row->actor_id)->all());
        $this->assertDatabaseHas('role_permissions',['role_code'=>'moderator','permission_code'=>'suspend-users']);
        $this->assertDatabaseHas('role_permissions',['role_code'=>'sysop','permission_code'=>'manage-ranks']);
    }

    private function account(string $rank): User
    {
        $account = User::factory()->create();
        $account->forceFill(['status'=>'active','rank'=>$rank])->save();

        return $account;
    }
}
