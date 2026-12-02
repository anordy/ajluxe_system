<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day a sale counts in reports (sales, profit, debts): the day the car came in for a garage job,
 * the day of the sale for spare parts. The invoice date (printed) and payment dates stay as they are.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->date('sale_date')->nullable()->after('date')->index();
        });
        DB::table('invoices')->update(['sale_date' => DB::raw('date')]);
        DB::table('invoices')->whereNotNull('job_card_id')->update([
            'sale_date' => DB::raw('COALESCE((SELECT date(j.received_at) FROM job_cards j WHERE j.id = invoices.job_card_id), invoices.date)'),
        ]);
    }

    public function down(): void
    {
        Schema::table('invoices', fn (Blueprint $t) => $t->dropColumn('sale_date'));
    }
};
