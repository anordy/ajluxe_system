<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Insurance documents (replaces the hand-written books): a proforma invoice sent to the insurer for approval,
 * then a tax invoice once the claim is approved. Kept apart from shop sales and stock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_documents', function (Blueprint $t) {
            $t->id();
            $t->string('type', 10)->index();                         // proforma | invoice
            $t->string('number', 30)->unique();
            $t->date('date');
            $t->string('status', 12)->default('draft')->index();    // proforma: draft, sent, approved, rejected, invoiced · invoice: unpaid, paid · both: cancelled
            $t->foreignId('proforma_id')->nullable()->constrained('insurance_documents')->nullOnDelete();
            $t->string('insurer_name')->index();
            $t->string('insurer_address', 300)->nullable();
            $t->string('insurer_tin', 40)->nullable();
            $t->string('claim_no', 60)->nullable()->index();
            $t->string('policy_no', 60)->nullable();
            $t->string('insured_name')->nullable();
            $t->string('insured_phone', 40)->nullable();
            $t->string('vehicle_reg', 20)->index();
            $t->string('vehicle', 100)->nullable();                  // "Subaru Forester SJ"
            $t->string('chassis_no', 60)->nullable();
            $t->decimal('materials_total', 14, 2)->default(0);
            $t->decimal('labour_charge', 14, 2)->default(0);
            $t->decimal('vat_rate', 5, 2)->default(0);
            $t->decimal('vat_amount', 14, 2)->default(0);
            $t->decimal('grand_total', 14, 2)->default(0);
            $t->decimal('paid_amount', 14, 2)->default(0);
            $t->date('paid_on')->nullable();
            $t->string('payment_ref', 100)->nullable();
            $t->text('notes')->nullable();
            $t->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });

        Schema::create('insurance_document_items', function (Blueprint $t) {
            $t->id();
            $t->foreignId('insurance_document_id')->constrained()->cascadeOnDelete();
            $t->unsignedSmallInteger('position')->default(0);
            $t->string('description');
            $t->decimal('qty', 10, 2)->default(1);
            $t->decimal('rate', 14, 2)->default(0);
            $t->decimal('amount', 14, 2)->default(0);
        });

        \Illuminate\Support\Facades\Cache::forget('app.settings');     // pick up the new PF / TI number prefixes
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_document_items');
        Schema::dropIfExists('insurance_documents');
    }
};
