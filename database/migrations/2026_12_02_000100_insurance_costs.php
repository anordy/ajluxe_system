<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the garage pays for each insurance job (never printed), so profit can be seen. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_document_items', function (Blueprint $t) {
            $t->decimal('cost', 14, 2)->default(0)->after('rate');          // what we pay, per unit
        });
        Schema::table('insurance_documents', function (Blueprint $t) {
            $t->decimal('labour_cost', 14, 2)->default(0)->after('labour_charge'); // what we pay the panel beater / painter
            $t->decimal('cost_total', 14, 2)->default(0)->after('grand_total');
        });
    }

    public function down(): void
    {
        Schema::table('insurance_document_items', fn (Blueprint $t) => $t->dropColumn('cost'));
        Schema::table('insurance_documents', fn (Blueprint $t) => $t->dropColumn(['labour_cost', 'cost_total']));
    }
};
