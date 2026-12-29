<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MasteryX deep-green brand colour: shops still on the old orange default
 * move to deep green; a colour the owner chose themselves is left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        DB::table('settings')
            ->where('group', 'business')->where('key', 'primary_color')
            ->whereIn('value', ['"#F48721"', '"#f48721"'])
            ->update(['value' => '"#065F46"', 'updated_at' => now()]);
        DB::table('settings')
            ->where('group', 'business')->where('key', 'accent_color')
            ->whereIn('value', ['"#F48721"', '"#f48721"'])
            ->update(['value' => '"#0B7A55"', 'updated_at' => now()]);
        Cache::forget('fbecomsolutionit.settings.v1');
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }
        DB::table('settings')
            ->where('group', 'business')->whereIn('key', ['primary_color', 'accent_color'])
            ->whereIn('value', ['"#065F46"', '"#0B7A55"'])
            ->update(['value' => '"#F48721"', 'updated_at' => now()]);
        Cache::forget('fbecomsolutionit.settings.v1');
    }
};
