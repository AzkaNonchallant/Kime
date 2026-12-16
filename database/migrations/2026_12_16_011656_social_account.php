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
        Schema::create('social_account', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('provider', 30);
            $table->string('id_user_provider', 160);
            $table->string('email_provider', 191)->nullable();
            $table->timestamps();

            $table->unique(['provider', 'id_user_provider'], 'uq_social_account_provider_user');
            $table->index('user_id', 'idx_social_account_user');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('social_account');
    }
};
