<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A plate can now be kept under its owner AND under insurance companies (for claims),
 * so it is unique per customer instead of across the whole system.
 * The rule "only one person/company owner per plate" is checked when saving a vehicle.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $t) {
            $t->dropUnique(['reg_no']);
            $t->index('reg_no');
            $t->unique(['customer_id', 'reg_no']);
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $t) {
            $t->dropUnique(['customer_id', 'reg_no']);
            $t->dropIndex(['reg_no']);
            $t->unique('reg_no');
        });
    }
};
