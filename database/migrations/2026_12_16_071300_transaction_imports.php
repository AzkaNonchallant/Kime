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
        Schema::create('transaction_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnUpdate()->cascadeOnDelete();
            $table->foreignId('transaction_id')->nullable()->constrained('transactions')->cascadeOnUpdate()->nullOnDelete();
            $table->string('source_type', 24);
            $table->string('idempotency_key', 120);
            $table->string('external_reference', 191)->nullable();
            $table->decimal('parsed_amount', 15, 2)->nullable();
            $table->char('parsed_currency', 3)->nullable();
            $table->string('parsed_merchant', 180)->nullable();
            $table->dateTime('parsed_transaction_at')->nullable();
            $table->dateTime('imported_at');
            $table->string('status', 24)->default('menunggu');
            $table->decimal('confidence', 5, 2)->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'idempotency_key'], 'uq_transaction_imports_user_idempotency');
            $table->unique('transaction_id', 'uq_transaction_imports_transaction');
            $table->index(['user_id', 'status'], 'idx_transaction_imports_user_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transaction_imports');
    }
};
