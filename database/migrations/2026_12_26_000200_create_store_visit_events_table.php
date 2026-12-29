<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per storefront page view, for the admin Reports page: which page
 * a visitor opened, when, where they came from, and their device. "visitor"
 * is the same random id from the hs_vid cookie that lasts one day (see
 * StoreVisits): no name, phone, IP address or full user agent is stored, and
 * referrers keep only the host, never the full URL. Rows older than 30 days
 * are deleted by fbecomsolutionit:prune.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('store_visit_events', function (Blueprint $table) {
            $table->id();
            $table->date('day');
            $table->char('visitor', 32);
            $table->string('path', 500);
            $table->string('title', 191)->nullable();
            $table->string('referrer', 191)->nullable(); // external host only, e.g. facebook.com
            $table->string('source', 8)->default('organic'); // organic | ads
            $table->string('device', 8)->default('desktop'); // mobile | tablet | desktop
            $table->timestamps();
            $table->index(['day', 'created_at']);
            $table->index(['visitor', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('store_visit_events');
    }
};
