<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_preferences', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('web')->default(true);
            $table->boolean('email')->default(false);
            $table->boolean('telegram')->default(false);
            $table->json('days');
            $table->boolean('weekly')->default(false);
            $table->boolean('monthly')->default(false);
        });
        Schema::create('subscription_alert_settings', function (Blueprint $table): void {
            $table->foreignId('subscription_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(true);
            $table->json('days')->nullable();
        });
        Schema::create('subscription_alerts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('subscription_id')->nullable()->constrained()->nullOnDelete();
            $table->char('event_key', 64)->unique();
            $table->string('kind', 16);
            $table->string('label')->nullable();
            $table->date('event_date');
            $table->date('scheduled_for');
            $table->unsignedTinyInteger('lead_days')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'id']);
        });
        Schema::create('alert_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('subscription_alert_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 12);
            $table->string('status', 12)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->unique(['subscription_alert_id', 'channel']);
            $table->index(['status', 'next_attempt_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_deliveries');
        Schema::dropIfExists('subscription_alerts');
        Schema::dropIfExists('subscription_alert_settings');
        Schema::dropIfExists('alert_preferences');
    }
};
