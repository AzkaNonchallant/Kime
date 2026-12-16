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
        Schema::create('exercise_program_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercise_program_id')->constrained('exercise_program')->cascadeOnUpdate()->cascadeOnDelete();
            $table->tinyInteger('day_of_week');
            $table->string('day_name', 100);
            $table->string('day_type', 20)->default('training');
            $table->time('schedule_time')->nullable();
            $table->smallInteger('sort_order')->default(0);

            $table->unique(['exercise_program_id', 'day_of_week'], 'uq_exercise_program_day');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exercise_program_days');
    }
};
