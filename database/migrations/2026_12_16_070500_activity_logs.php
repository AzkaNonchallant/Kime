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
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('activity_id')->constrained('activities')->cascadeOnUpdate()->cascadeOnDelete();
            $table->date('date');
            // berhasil, gagal, belum_dinilai, dilewati
            $table->string('status', 24)->default('belum_dinilai');
            $table->text('notes')->nullable();
            $table->dateTime('assessed_at')->nullable();
            $table->timestamps();

            $table->unique(['activity_id', 'date'], 'uq_activity_logs_activity_date');
            $table->index('date', 'idx_activity_logs_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
