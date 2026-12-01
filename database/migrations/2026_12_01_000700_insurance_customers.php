<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Insurance companies are kept as customers of type "Insurance" with their TIN and VRN,
 * so proformas and tax invoices can pick them from a list.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', fn (Blueprint $t) => $t->string('vrn', 40)->nullable()->after('tin'));
        Schema::table('insurance_documents', function (Blueprint $t) {
            $t->foreignId('insurer_customer_id')->nullable()->after('proforma_id')->constrained('customers')->nullOnDelete();
            $t->string('insurer_vrn', 40)->nullable()->after('insurer_tin');
        });

        if (! DB::table('list_options')->where('list', 'customer_type')->where('value', 'Insurance')->exists()) {
            DB::table('list_options')->insert(['list' => 'customer_type', 'value' => 'Insurance',
                'sort_order' => (int) DB::table('list_options')->where('list', 'customer_type')->max('sort_order') + 1,
                'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::forget('list.customer_type');
    }

    public function down(): void
    {
        Schema::table('insurance_documents', function (Blueprint $t) {
            $t->dropConstrainedForeignId('insurer_customer_id');
            $t->dropColumn('insurer_vrn');
        });
        Schema::table('customers', fn (Blueprint $t) => $t->dropColumn('vrn'));
    }
};
