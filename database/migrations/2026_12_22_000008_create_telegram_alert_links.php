<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('telegram_alert_links', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('chat_fingerprint', 64)->unique();
            $table->text('chat');
            $table->timestamp('linked_at');
        });
        Schema::create('telegram_link_challenges', function (Blueprint $table): void {
            $table->foreignId('user_id')->primary()->constrained()->cascadeOnDelete();
            $table->char('challenge', 64)->unique();
            $table->char('browser', 64);
            $table->timestamp('expires_at');
            $table->text('chat')->nullable();
            $table->string('confirmation')->nullable();
        });
        Schema::create('telegram_alert_updates', function (Blueprint $table): void {
            $table->unsignedBigInteger('update_id')->primary();
            $table->timestamp('received_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('telegram_alert_updates');
        Schema::dropIfExists('telegram_link_challenges');
        Schema::dropIfExists('telegram_alert_links');
    }
};
