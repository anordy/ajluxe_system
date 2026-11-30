<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Counts website visits straight into Google Analytics (G-JZ3G83KR46) instead of the empty Tag Manager container. */
return new class extends Migration
{
    public function up(): void
    {
        $value = (string) DB::table('settings')->where('key', 'ga_measurement_id')->value('value');
        if (in_array(strtoupper(trim($value)), ['', 'GTM-M35VX85C'], true)) {
            DB::table('settings')->updateOrInsert(['key' => 'ga_measurement_id'], ['value' => 'G-JZ3G83KR46', 'updated_at' => now(), 'created_at' => now()]);
        }
        Cache::forget('app.settings');
    }

    public function down(): void
    {
    }
};
