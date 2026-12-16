<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->boolean('todo_reminders')->default(true);
            $table->boolean('workout_reminders')->default(true);
            $table->boolean('activity_reminders')->default(true);
            $table->boolean('daily_summary')->default(true);
            $table->boolean('import_pending')->default(true);
            $table->boolean('push_enabled')->default(false);
            $table->time('daily_summary_time')->default('20:00:00');
            $table->timestamps();

            $table->unique('user_id', 'uq_user_settings_user');
        });

        // Tabel notifikasi internal (brief §6.10). Tidak memakai tabel bawaan
        // Laravel agar dapat menyimpan jenis, kunci deduplikasi, dan metadata
        // yang langsung dipakai klien.
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('kind', 40);
            $table->string('dedupe_key', 160);
            $table->string('title', 180);
            $table->text('body')->nullable();
            $table->json('meta')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'dedupe_key'], 'uq_notifications_user_dedupe');
            $table->index(['user_id', 'read_at'], 'idx_notifications_user_read');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
        Schema::dropIfExists('user_settings');
    }
};
