<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** La fecha representa el primer día del mes civil de ese titular. */
    public function up(): void
    {
        Schema::create('budgets', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('period');
            $table->char('currency', 3);
            $table->unsignedBigInteger('amount_minor');
            $table->timestamps();
            $table->unique(['user_id', 'period', 'currency']);
        });
    }

    /** Retira solo la tabla del tramo. La copia de presupuestos precede a esta operación. */
    public function down(): void
    {
        Schema::dropIfExists('budgets');
    }
};
