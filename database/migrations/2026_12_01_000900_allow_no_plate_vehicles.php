<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cars without a plate yet are saved as "NO PLATE" (told apart by chassis), and one customer
 * may have several of them, so the plate is no longer unique per customer in the database.
 * Real plates are still checked when a vehicle is saved (Vehicle::plateProblem).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $t) {
            $t->index('customer_id');                    // keeps the customer foreign key indexed
            $t->dropUnique(['customer_id', 'reg_no']);
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $t) {
            $t->unique(['customer_id', 'reg_no']);
            $t->dropIndex(['customer_id']);
        });
    }
};
