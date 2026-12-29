<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Collections / payments against a due entry (Phase B5). A payment may also
 * move money through a cash account — DueEntry::recordPayment() writes the
 * matching cash_transactions row, so the cash balance and cash-flow stay true.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('due_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('due_entry_id')->constrained()->cascadeOnDelete();
            $table->foreignId('cash_account_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('amount'); // poisha
            $table->date('paid_on');
            $table->string('method', 30)->default('cash'); // cash | bank | bkash | nagad | other
            $table->string('note', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['due_entry_id', 'paid_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('due_payments');
    }
};
