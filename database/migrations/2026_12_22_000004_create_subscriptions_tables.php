<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_categories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('name_en', 120)->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'name']);
        });
        foreach (json_decode(file_get_contents(database_path('data/catalog.json')), true, flags: JSON_THROW_ON_ERROR)['categories'] as $entry) {
            DB::table('expense_categories')->insert(['name' => $entry['name_es'], 'name_en' => $entry['name_en']]);
        }

        Schema::create('subscriptions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('expense_category_id')->constrained()->restrictOnDelete();
            $table->foreignId('catalog_service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 160);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->date('start_date');
            $table->date('anchor_date');
            $table->date('next_renewal_date')->nullable();
            $table->date('trial_end_date')->nullable();
            $table->date('end_date')->nullable();
            $table->date('resume_date')->nullable();
            $table->date('state_date')->nullable();
            $table->string('frequency_unit', 8);
            $table->unsignedSmallInteger('frequency_interval');
            $table->string('status', 12)->default('active');
            $table->boolean('auto_renew')->default(true);
            $table->string('payment_label', 120)->nullable();
            $table->string('url', 500)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'next_renewal_date']);
        });
        Schema::create('subscription_history', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_id')->constrained()->cascadeOnDelete();
            $table->string('event_type', 24);
            $table->date('effective_date');
            $table->json('snapshot');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_history');
        Schema::dropIfExists('subscriptions');
        Schema::dropIfExists('expense_categories');
    }
};
