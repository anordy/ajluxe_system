<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The day of the accident, printed on the Repairs Satisfaction Note. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_documents', function (Blueprint $t) {
            $t->date('accident_date')->nullable()->after('policy_no');
        });
    }

    public function down(): void
    {
        Schema::table('insurance_documents', fn (Blueprint $t) => $t->dropColumn('accident_date'));
    }
};
