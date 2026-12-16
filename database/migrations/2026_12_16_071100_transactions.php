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
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('finance_category_id')->nullable()->constrained('finance_categories')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('wallet_id')->constrained('wallet')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('destination_wallet_id')->nullable()->constrained('wallet')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('transaction_type', 20);
            $table->string('status', 24)->default('terkonfirmasi');
            $table->decimal('amount', 15, 2);
            $table->char('currency', 3)->default('IDR');
            $table->string('merchant', 180)->nullable();
            $table->dateTime('transaction_at');
            $table->string('source', 24)->default('manual');
            $table->string('idempotency_key', 100)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'uq_transactions_user_idempotency');
            $table->index(['user_id', 'transaction_at'], 'idx_transactions_user_time');
            $table->index(['user_id', 'status'], 'idx_transactions_user_status');
            $table->index('finance_category_id', 'idx_transactions_category');
            $table->index('wallet_id', 'idx_transactions_wallet');
            $table->index('destination_wallet_id', 'idx_transactions_destination_wallet');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
