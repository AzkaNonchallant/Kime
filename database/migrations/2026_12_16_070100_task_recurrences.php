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
        Schema::create('task_recurrences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_id')->constrained('tasks')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('frequency', 20);
            $table->smallInteger('repeat_interval')->default(1);
            $table->date('start_date');
            $table->date('end_date')->nullable();
            $table->dateTime('next_at')->nullable();
            $table->timestamps();

            $table->unique('task_id', 'uq_task_recurrences_task');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('task_recurrences');
    }
};
