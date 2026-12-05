<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Files kept with an insurance claim (attached to its proforma, or the tax invoice when there is no proforma):
 * the EFD receipt, the satisfaction note signed by the owner, the insurer's approval, others.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('insurance_attachments', function (Blueprint $t) {
            $t->id();
            $t->foreignId('insurance_document_id')->constrained('insurance_documents')->cascadeOnDelete();
            $t->string('kind', 20)->index();              // efd · signed_note · approval · other
            $t->string('path');
            $t->string('original_name');
            $t->string('mime', 100)->nullable();
            $t->unsignedInteger('size')->default(0);
            $t->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('insurance_attachments');
    }
};
