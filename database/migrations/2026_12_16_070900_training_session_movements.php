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
        Schema::create('training_session_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_session_id')->constrained('training_sessions')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('exercise_movement_id')->nullable()->constrained('exercise_movement')->cascadeOnUpdate()->nullOnDelete();
            $table->string('movement_name', 150);
            $table->smallInteger('sort_order')->default(0);
            $table->text('notes')->nullable();

            $table->unique(['training_session_id', 'sort_order'], 'uq_training_session_movement_order');
            $table->index('exercise_movement_id', 'idx_training_session_movement');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('training_session_movements');
    }
};
