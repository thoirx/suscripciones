<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** La fecha y el ID permiten consultar y recorrer los empates sin depender del actor. */
    public function up(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->index(['created_at', 'id'], 'audit_logs_time_id_index'));
    }

    public function down(): void
    {
        Schema::table('audit_logs', fn (Blueprint $table) => $table->dropIndex('audit_logs_time_id_index'));
    }
};
