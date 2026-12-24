<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::table(config('auth.passwords.users.table'))->delete();

        Schema::create('account_codes', function (Blueprint $table): void {
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('purpose', 12);
            $table->char('digest', 64);
            $table->timestamp('issued_at');
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts');
            $table->timestamp('consumed_at')->nullable();
            $table->primary(['user_id', 'purpose']);
        });

    }

    public function down(): void
    {
        Schema::dropIfExists('account_codes');
    }
};
