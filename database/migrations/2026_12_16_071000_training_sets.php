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
        Schema::create('training_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('training_session_movement_id')->constrained('training_session_movements')->cascadeOnUpdate()->cascadeOnDelete();
            $table->tinyInteger('set_number');
            $table->decimal('weight', 8, 2)->nullable();
            $table->smallInteger('reps')->nullable();
            $table->boolean('completed')->default(false);
            $table->dateTime('completed_at')->nullable();
            $table->string('notes', 500)->nullable();

            $table->unique(['training_session_movement_id', 'set_number'], 'uq_training_set_number');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('training_sets');
    }
};
