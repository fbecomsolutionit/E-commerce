<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Journal entries (Phase B5): a dated, numbered, balanced double-entry record.
 * Lines live in journal_entry_lines; account names are free text (no chart of
 * accounts table — the shop's accounts are the cash accounts + plain labels).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->string('entry_no', 20)->unique(); // JE-20261229-001
            $table->date('entry_date');
            $table->string('memo', 255)->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->index('entry_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('journal_entries');
    }
};
