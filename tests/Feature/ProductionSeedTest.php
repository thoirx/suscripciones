<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ProductionSeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_default_initialization_preserves_operating_decisions_and_grants(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->seed();
        $this->assertDatabaseCount('users', 0);
        $this->assertSame(
            ['catalog_import' => '1', 'manual_approval' => '1', 'registration_open' => '1'],
            DB::table('settings')->orderBy('key')->pluck('value', 'key')->all(),
        );

        $account = User::factory()->create(['rank' => 'sysop', 'status' => 'active']);
        DB::table('settings')->whereIn('key', ['manual_approval', 'registration_open'])->update(['value' => '0']);
        DB::table('role_permissions')->where(['role_code' => 'administrator', 'permission_code' => 'manage-catalog'])->delete();
        $grants = DB::table('role_permissions')->orderBy('role_code')->orderBy('permission_code')->get()->toArray();
        $user = $account->fresh()->getAttributes();

        $this->seed();

        $this->assertDatabaseCount('users', 1);
        $this->assertSame($user, $account->fresh()->getAttributes());
        $this->assertEquals($grants, DB::table('role_permissions')->orderBy('role_code')->orderBy('permission_code')->get()->toArray());
        $this->assertSame(
            ['catalog_import' => '1', 'manual_approval' => '0', 'registration_open' => '0'],
            DB::table('settings')->orderBy('key')->pluck('value', 'key')->all(),
        );
    }
}
