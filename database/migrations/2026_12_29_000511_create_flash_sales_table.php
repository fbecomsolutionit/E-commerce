<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Flash sales: one product at one flash price for a time window.
 * - flash_price is in poisha (like products.price).
 * - stock_cap is how many units may sell at the flash price (null = no cap);
 *   sold_count counts units actually ordered at the flash price. When the
 *   cap is reached the deal is sold out and the normal price returns.
 * - The sale only applies while is_active and inside starts_at/ends_at
 *   (either end may be empty: start now / never end).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('flash_sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->unsignedInteger('flash_price');
            $table->unsignedInteger('stock_cap')->nullable();
            $table->unsignedInteger('sold_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->index(['product_id', 'is_active']);
            $table->index(['is_active', 'starts_at', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('flash_sales');
    }
};
