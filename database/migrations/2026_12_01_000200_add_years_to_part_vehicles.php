<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The website finds parts by make → model → YEAR (most people know their car's year, not its engine).
 * Each "part fits this car" row gets a year range; existing rows take the years of their engine,
 * or of the car model, and stay open (all years) when neither has years.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('part_vehicles', function (Blueprint $t) {
            $t->unsignedSmallInteger('year_from')->nullable()->after('car_engine_id');
            $t->unsignedSmallInteger('year_to')->nullable()->after('year_from');
            $t->index('part_id');                       // keeps the part_id foreign key indexed once the unique key goes
        });
        Schema::table('part_vehicles', function (Blueprint $t) {
            $t->dropUnique(['part_id', 'car_model_id', 'car_engine_id']);   // one car may now be listed for several year ranges
        });

        foreach (DB::table('part_vehicles')->get() as $row) {
            $src = $row->car_engine_id ? DB::table('car_engines')->where('id', $row->car_engine_id)->first(['year_from', 'year_to']) : null;
            if (! $src || (! $src->year_from && ! $src->year_to)) {
                $src = DB::table('car_models')->where('id', $row->car_model_id)->first(['year_from', 'year_to']);
            }
            if ($src && ($src->year_from || $src->year_to)) {
                DB::table('part_vehicles')->where('id', $row->id)->update(['year_from' => $src->year_from, 'year_to' => $src->year_to]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('part_vehicles', function (Blueprint $t) {
            $t->dropColumn(['year_from', 'year_to']);
        });
        Schema::table('part_vehicles', function (Blueprint $t) {
            $t->unique(['part_id', 'car_model_id', 'car_engine_id']);
        });
        Schema::table('part_vehicles', function (Blueprint $t) {
            $t->dropIndex(['part_id']);
        });
    }
};
