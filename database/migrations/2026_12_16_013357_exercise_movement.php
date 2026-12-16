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
        Schema::create('exercise_movement', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->string('name', 150);
            $table->string('body_part', 80)->nullable();
            $table->string('tools', 100)->nullable();
            $table->text('instruction')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->index('user_id', 'idx_exercise_movement_user');
            $table->index('name', 'idx_exercise_movement_name');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('exercise_movement');
    }
};
