<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** La clave agrega observaciones anónimas. El índice temporal permite filtros y bajas por lotes. */
    public function up(): void
    {
        Schema::create('monitor_buckets', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bucket');
            $table->string('signal', 12);
            $table->string('dimension', 32);
            $table->unsignedTinyInteger('status_class');
            $table->unsignedInteger('upper_bound');
            $table->unsignedBigInteger('samples');
            $table->unique(['bucket', 'signal', 'dimension', 'status_class', 'upper_bound'], 'monitor_bucket_dimensions_unique');
            $table->index(['signal', 'dimension', 'bucket'], 'monitor_signal_time_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monitor_buckets');
    }
};
