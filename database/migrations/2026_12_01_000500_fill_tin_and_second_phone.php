<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Fill the TIN and second phone from the company's own invoice book, only where Settings left them empty. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['tin' => '141-232-332', 'phone2' => '+255 754 711 117'] as $key => $value) {
            $current = DB::table('settings')->where('key', $key)->value('value');
            if ($current === null || trim((string) $current) === '') {
                DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        Cache::forget('app.settings');
    }

    public function down(): void
    {
    }
};
