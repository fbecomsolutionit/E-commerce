<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * L-23: DB-level guard against two active shipments per order. MariaDB has
 * no partial unique index, so a STORED generated column holds order_id only
 * while the shipment is active (NULL otherwise) and a unique index on it
 * allows at most one active shipment per order. NULLs never collide in a
 * unique index, so any number of inactive (cancelled / re-booked) shipments
 * per order is still fine.
 *
 * Also L-22: orders.delivered_total snapshots the order total at the moment
 * of the Delivered transition, so customer total_spent is priced at what was
 * actually delivered even if the order is edited afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table) {
            $table->unsignedBigInteger('active_order_id')->nullable()
                ->storedAs('CASE WHEN is_active THEN order_id ELSE NULL END');
            $table->unique('active_order_id');
        });

        Schema::table('orders', function (Blueprint $table) {
            $table->unsignedBigInteger('delivered_total')->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn('delivered_total');
        });

        Schema::table('shipments', function (Blueprint $table) {
            $table->dropUnique(['active_order_id']);
            $table->dropColumn('active_order_id');
        });
    }
};
