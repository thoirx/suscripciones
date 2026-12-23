<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalog_logos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('catalog_service_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->char('sha256',64);
            $table->string('source',500);
            $table->string('terms',500);
            $table->string('attribution',240)->nullable();
            $table->string('status',20)->default('pending');
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('approval_reference',240)->nullable();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
            $table->index(['catalog_service_id','status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_logos');
    }
};
