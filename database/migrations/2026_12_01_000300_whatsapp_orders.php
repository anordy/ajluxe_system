<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp orders in the dashboard:
 *  - every tap on "Order on WhatsApp" on the website is kept as an enquiry (what, how many, when, who if logged in);
 *  - a sale records where the order came from (walk-in, WhatsApp, phone, Instagram, Facebook).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $t) {
            $t->string('sold_via', 20)->nullable()->after('type')->index();
        });

        Schema::create('whatsapp_enquiries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('part_id')->nullable()->constrained()->nullOnDelete();
            $t->string('part_name');                                 // kept if the part is deleted later
            $t->decimal('qty', 10, 2)->default(1);
            $t->decimal('unit_price', 14, 2)->default(0);
            $t->foreignId('shop_customer_id')->nullable()->constrained('shop_customers')->nullOnDelete();
            $t->string('visitor', 64)->nullable()->index();          // hashed session, to merge repeated taps
            $t->string('status', 20)->default('new')->index();      // new | sold | no_sale
            $t->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('handled_at')->nullable();
            $t->string('note', 200)->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_enquiries');
        Schema::table('invoices', function (Blueprint $t) {
            $t->dropIndex(['sold_via']);
            $t->dropColumn('sold_via');
        });
    }
};
