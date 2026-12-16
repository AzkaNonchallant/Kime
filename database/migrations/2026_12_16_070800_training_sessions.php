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
        Schema::create('training_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('exercise_program_day_id')->nullable()->constrained('exercise_program_days')->cascadeOnUpdate()->nullOnDelete();
            $table->string('session_name', 150);
            $table->date('scheduled_date');
            $table->time('scheduled_time')->nullable();
            $table->string('status', 24)->default('dijadwalkan');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->integer('duration_seconds')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'scheduled_date'], 'idx_training_sessions_user_date');
            $table->index(['status', 'scheduled_date'], 'idx_training_sessions_status_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('training_sessions');
    }
};
