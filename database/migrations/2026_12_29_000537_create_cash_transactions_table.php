<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Money in / out of one cash account (Phase B5). This is the single source for
 * account balances and the cash-flow report. reference_type/reference_id is a
 * polymorphic link (e.g. Expense, DuePayment) — informational only, no FK.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cash_account_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 8); // in | out
            $table->bigInteger('amount'); // poisha
            $table->string('category', 40); // sale | expense | due_collection | due_payment | owner | transfer | other
            $table->string('reference_type', 80)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note', 255)->nullable();
            $table->date('transacted_on');
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['cash_account_id', 'transacted_on']);
            $table->index(['category', 'transacted_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_transactions');
    }
};
