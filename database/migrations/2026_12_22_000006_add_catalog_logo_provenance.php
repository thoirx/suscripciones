<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('catalog_logos', function (Blueprint $table): void {
            $table->json('provenance')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('catalog_logos', function (Blueprint $table): void {
            $table->dropColumn('provenance');
        });
    }
};
