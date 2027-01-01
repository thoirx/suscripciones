<?php

/* Nota de aprendizaje. Guarda nombres alternativos con el servicio que ya tiene un slug estable. */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_services', function (Blueprint $table): void {
            // Una ficha antigua puede carecer de alias. Las filas y referencias existentes conservan sus IDs.
            $table->json('aliases')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_services', function (Blueprint $table): void {
            $table->dropColumn('aliases');
        });
    }
};
