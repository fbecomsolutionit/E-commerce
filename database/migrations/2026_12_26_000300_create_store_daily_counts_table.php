<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per day per counter, for the admin Reports page: small daily totals
 * the shop counts itself, e.g. add-to-cart taps. No visitor data at all — just
 * a date, a key and a number. Rows older than 400 days are deleted by
 * fbecomsolutionit:prune, like the store_visits rows.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_daily_counts', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->string('key', 32);
            $table->unsignedInteger('count')->default(0);
            $table->unique(['day', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_daily_counts');
    }
};
