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
        Schema::create('activity_schedule_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_schedule_id')->constrained('activity_schedules')->cascadeOnUpdate()->cascadeOnDelete();
            $table->tinyInteger('day_of_week');

            $table->unique(['activity_schedule_id', 'day_of_week'], 'uq_activity_schedule_day');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_schedule_days');
    }
};
