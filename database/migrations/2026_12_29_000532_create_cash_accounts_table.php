<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cash / bank / mobile-banking accounts (Phase B5). Balances are derived, never
 * stored: opening_balance + cash_transactions in − out. Money is integer poisha.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80); // e.g. "Cash drawer", "bKash 017…", "DBBL current"
            $table->string('type', 16); // cash | bank | mobile
            $table->string('account_number', 40)->nullable();
            $table->bigInteger('opening_balance')->default(0); // poisha, at the date the account starts
            $table->boolean('is_active')->default(true);
            $table->string('note', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_accounts');
    }
};
