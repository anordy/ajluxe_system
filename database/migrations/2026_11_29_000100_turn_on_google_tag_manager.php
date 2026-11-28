<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Turns on the shop's Google Tag Manager container (Settings › Business Profile) unless an ID is already set. */
return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'ga_measurement_id')->first();
        if (! $row) {
            DB::table('settings')->insert(['key' => 'ga_measurement_id', 'value' => 'GTM-M35VX85C', 'created_at' => now(), 'updated_at' => now()]);
        } elseif (trim((string) $row->value) === '') {
            DB::table('settings')->where('key', 'ga_measurement_id')->update(['value' => 'GTM-M35VX85C', 'updated_at' => now()]);
        }
        Cache::forget('app.settings');
    }

    public function down(): void
    {
    }
};
