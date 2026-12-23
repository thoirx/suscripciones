<?php

use App\Enums\Rank;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('roles', function (Blueprint $table): void {
            $table->string('code', 16)->primary();
        });
        Schema::create('permissions', function (Blueprint $table): void {
            $table->string('code', 32)->primary();
        });
        Schema::create('role_permissions', function (Blueprint $table): void {
            $table->string('role_code', 16);
            $table->string('permission_code', 32);
            $table->primary(['role_code', 'permission_code']);
            $table->foreign('role_code')->references('code')->on('roles')->cascadeOnDelete();
            $table->foreign('permission_code')->references('code')->on('permissions')->restrictOnDelete();
        });
        foreach (Rank::cases() as $rank) {
            DB::table('roles')->insert(['code' => $rank->value]);
            foreach ($rank->permissions() as $permission) {
                DB::table('permissions')->insertOrIgnore(['code' => $permission]);
                DB::table('role_permissions')->insert(['role_code' => $rank->value, 'permission_code' => $permission]);
            }
        }

        Schema::table('users', function (Blueprint $table): void {
            $table->string('rank', 16)->default('user');
            $table->foreign('rank')->references('code')->on('roles')->restrictOnDelete();
            $table->string('status', 24)->default('pending_verification')->index();
            $table->timestamp('approved_at')->nullable();
            $table->unsignedInteger('auth_version')->default(0);
            $table->string('currency', 3)->default('EUR');
            $table->string('timezone', 64)->default('Europe/Madrid');
        });
        DB::table('users')->whereNotNull('email_verified_at')->update(['status' => 'pending_approval']);

        Schema::create('settings', function (Blueprint $table): void {
            $table->string('key', 64)->primary();
            $table->string('value', 64);
        });
        DB::table('settings')->insert(['key' => 'manual_approval', 'value' => '1']);
        Schema::create('audit_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('target_type', 40);
            $table->unsignedBigInteger('target_id')->nullable();
            $table->string('action', 64);
            $table->string('result', 24)->default('ok');
            $table->json('changes')->nullable();
            $table->uuid('request_id');
            $table->timestamp('created_at');
            $table->index(['actor_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('settings');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['rank']);
            $table->dropIndex(['status']);
            $table->dropColumn(['rank', 'status', 'approved_at', 'auth_version', 'currency', 'timezone']);
        });
        Schema::dropIfExists('role_permissions');
        Schema::dropIfExists('permissions');
        Schema::dropIfExists('roles');
    }
};
