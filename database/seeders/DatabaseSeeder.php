<?php

namespace Database\Seeders;

use App\Services\ManageAccountAccess;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Migrations establish the schema and grants. Preserve any operating decisions.
        DB::table('settings')->insertOrIgnore([
            ['key' => ManageAccountAccess::POLICY, 'value' => '1'],
            ['key' => 'registration_open', 'value' => '1'],
            ['key' => 'catalog_import', 'value' => '1'],
        ]);
    }
}
