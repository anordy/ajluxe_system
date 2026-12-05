<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The insurer's contact person for this claim (changes from time to time): WhatsApp and email go to them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('insurance_documents', function (Blueprint $t) {
            $t->string('contact_name', 120)->nullable()->after('insurer_vrn');
            $t->string('contact_phone', 30)->nullable()->after('contact_name');
            $t->string('contact_email', 150)->nullable()->after('contact_phone');
        });
    }

    public function down(): void
    {
        Schema::table('insurance_documents', fn (Blueprint $t) => $t->dropColumn(['contact_name', 'contact_phone', 'contact_email']));
    }
};
