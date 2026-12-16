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
        Schema::create('wallet_mutations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('transaction_id')->constrained('transactions')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained('wallet')->cascadeOnUpdate()->restrictOnDelete();
            $table->string('direction', 10);
            $table->decimal('amount', 15, 2);
            $table->decimal('balance_after', 15, 2)->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['transaction_id', 'wallet_id', 'direction'], 'uq_wallet_mutation_transaction_wallet_direction');
            $table->index(['wallet_id', 'created_at'], 'idx_wallet_mutations_wallet_created');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_mutations');
    }
};
