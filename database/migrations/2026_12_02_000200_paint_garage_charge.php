<?php

use Database\Seeders\GarageTariffSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Garage charge paint prices (customer pays the garage directly): added at 0, set them in Services. */
return new class extends Migration
{
    public function up(): void
    {
        // only where the paint price list is already in (a fresh install gets it from the seeder)
        if (DB::table('services')->where('code', 'like', 'PNT-%')->exists()) {
            GarageTariffSeeder::addGarageCharge();
        }
    }

    public function down(): void
    {
        DB::table('services')->where('code', 'like', 'PNT-%-WG')->orWhere('code', 'like', 'PNT-%-SG')->delete();
    }
};
