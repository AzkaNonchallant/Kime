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
        Schema::create('exercise_program_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('exercise_program_day_id')->constrained('exercise_program_days')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('exercise_movement_id')->constrained('exercise_movement')->cascadeOnUpdate()->restrictOnDelete();
            $table->smallInteger('sort_order')->default(0);
            $table->tinyInteger('target_sets')->default(3);
            $table->string('target_reps', 30)->default('8-12');
            $table->smallInteger('rest_seconds')->nullable();
            $table->text('notes')->nullable();

            $table->unique(['exercise_program_day_id', 'sort_order'], 'uq_exercise_program_movement_order');
            $table->index('exercise_movement_id', 'idx_exercise_program_movement');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exercise_program_movements');
    }
};
