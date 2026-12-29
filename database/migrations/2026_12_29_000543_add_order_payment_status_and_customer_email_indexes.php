<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-36: index the filterable column that had none — orders.payment_status
 * (the payment-reconcile job and the admin order list filter on it, while the
 * adjacent status column was already indexed). The customers.email index was
 * dropped from this migration: 2026_12_10_000100_add_customer_sign_in.php
 * already creates `customers_email_index`, so adding it again broke
 * migrate:fresh with a duplicate-key error.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->index('payment_status');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['payment_status']);
        });
    }
};
