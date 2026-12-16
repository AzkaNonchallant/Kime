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
        Schema::create('task_recurrence_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_recurrence_id')->constrained('task_recurrences')->cascadeOnUpdate()->cascadeOnDelete();
            $table->tinyInteger('day_of_week');

            $table->unique(['task_recurrence_id', 'day_of_week'], 'uq_task_recurrence_day');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_recurrence_days');
    }
};
