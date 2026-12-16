<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('activity_schedules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('frequency', 20)->default('mingguan');
            $table->smallInteger('repeat_interval')->default(1);
            $table->time('start_time')->nullable();
            $table->smallInteger('duration_minutes')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('activity_id', 'idx_activity_schedules_activity');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_schedules');
    }
};
