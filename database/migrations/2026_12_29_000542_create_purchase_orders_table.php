<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Purchase orders (C2): what the shop bought, from which supplier, at what
 * cost price — and what it still owes for it.
 *
 * - purchase_orders: one row per order. status draft → received (or
 *   cancelled while still a draft). Amounts in poisha. total_paid /
 *   balance_due are the supplier due for THIS purchase; there is no
 *   separate due ledger (another build owns that).
 * - purchase_order_items: one row per product/variant on the order, with
 *   the agreed cost price per unit at the time of the order.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number', 20)->unique();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->string('status', 16)->default('draft');           // draft | received | cancelled
            $table->unsignedInteger('subtotal')->default(0);          // agreed cost, poisha
            $table->unsignedInteger('total_paid')->default(0);        // paid to the supplier, poisha
            $table->unsignedInteger('balance_due')->default(0);       // subtotal - total_paid, poisha
            $table->text('note')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();

            $table->index(['supplier_id', 'status']);
            $table->index('status');
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('purchase_orders')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->restrictOnDelete();
            $table->foreignId('product_variant_id')->nullable()->constrained('product_variants')->nullOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('cost_price');                    // agreed cost per unit, poisha
            $table->unsignedInteger('line_total');                    // quantity * cost_price, poisha
            $table->timestamps();

            $table->index('purchase_order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_order_items');
        Schema::dropIfExists('purchase_orders');
    }
};
