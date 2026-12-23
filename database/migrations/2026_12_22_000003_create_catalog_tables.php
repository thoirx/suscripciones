<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 80)->unique();
            $table->string('name_es', 120);
            $table->string('name_en', 120);
            $table->boolean('active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
        Schema::create('catalog_services', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_category_id')->constrained()->restrictOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('name', 160);
            $table->boolean('active')->default(true);
            $table->string('logo_path')->nullable();
            $table->char('logo_sha256', 64)->nullable();
            $table->timestamp('logo_approved_at')->nullable();
            $table->timestamps();
            $table->index(['active', 'catalog_category_id', 'name']);
        });
        DB::table('settings')->insert(['key' => 'catalog_import', 'value' => '1']);
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_services');
        Schema::dropIfExists('catalog_categories');
        DB::table('settings')->where('key', 'catalog_import')->delete();
    }
};
