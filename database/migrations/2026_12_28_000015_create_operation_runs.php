<?php

/* Nota de aprendizaje. Crea el registro de ejecuciones y su exclusión mutua, reutilizando la cola Laravel. */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Guarda el ciclo y sus resultados agregados. El trabajo de Laravel solo transporta su identificador. */
    public function up(): void
    {
        Schema::create('operation_runs', function (Blueprint $table): void {
            $table->id();
            $table->string('operation', 20);
            $table->unsignedBigInteger('slot');
            $table->string('source', 12);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 16);
            $table->timestamp('requested_at');
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->json('counts')->nullable();
            $table->unique(['operation', 'slot']);
            $table->index(['status', 'id']);
        });

        Schema::create('operation_scheduler', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->timestamp('last_tick_at')->nullable();
        });
        DB::table('operation_scheduler')->insert(['id'=>1]);
        DB::table('permissions')->insertOrIgnore(['code'=>'operate-jobs']);
        DB::table('role_permissions')->insertOrIgnore(['role_code'=>'sysop', 'permission_code'=>'operate-jobs']);
    }

    public function down(): void
    {
        // El retorno exige drenar la cola dedicada. Los fallos históricos se conservan para conciliación.
        if (DB::table('jobs')->where('queue', 'zanevspace-operations')->exists()
            || DB::table('operation_runs')->whereIn('status', ['queued', 'running'])->exists()) {
            throw new \RuntimeException('Drain the operations queue before rolling back.');
        }
        DB::table('role_permissions')->where('permission_code', 'operate-jobs')->delete();
        DB::table('permissions')->where('code', 'operate-jobs')->delete();
        Schema::dropIfExists('operation_scheduler');
        Schema::dropIfExists('operation_runs');
    }
};
