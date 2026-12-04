<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A labour charge on the job card as one amount (like the discount), shown on its own line in the totals
 * of the proforma and invoice. On the invoice it is kept as one line marked is_labour_charge,
 * so sales and profit reports count it as labour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_cards', function (Blueprint $t) {
            $t->decimal('labour_charge', 14, 2)->default(0)->after('subtotal');
        });
        Schema::table('invoice_items', function (Blueprint $t) {
            $t->boolean('is_labour_charge')->default(false)->after('service_id');
        });
    }

    public function down(): void
    {
        Schema::table('job_cards', fn (Blueprint $t) => $t->dropColumn('labour_charge'));
        Schema::table('invoice_items', fn (Blueprint $t) => $t->dropColumn('is_labour_charge'));
    }
};
