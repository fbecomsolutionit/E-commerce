<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Due ledger (Phase B5): who owes the shop (receivable) and who the shop owes
 * (payable). The party is polymorphic — party_type customer|supplier + party_id
 * — with NO foreign key, so the ledger works with zero suppliers present (the
 * suppliers table is built by another worker in parallel) and with customers.
 * party_name is a snapshot, so the row stays readable even if the party record
 * is deleted. Payments live in due_payments.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('due_entries', function (Blueprint $table) {
            $table->id();
            $table->string('party_type', 16); // customer | supplier
            $table->unsignedBigInteger('party_id')->nullable(); // no FK on purpose (see above)
            $table->string('party_name', 120);
            $table->string('party_phone', 11)->nullable();
            $table->string('kind', 16); // receivable (they owe us) | payable (we owe them)
            $table->bigInteger('amount'); // poisha, the full due
            $table->date('due_date')->nullable();
            $table->string('reference', 120)->nullable(); // order no / invoice no / memo
            $table->string('note', 255)->nullable();
            $table->string('status', 16)->default('open'); // open | partial | paid
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index(['party_type', 'party_id']);
            $table->index(['kind', 'status']);
            $table->index('due_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('due_entries');
    }
};
