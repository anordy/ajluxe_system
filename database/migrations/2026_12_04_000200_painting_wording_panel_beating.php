<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Painting lines no longer say where / who painted ("(spray booth, garage charge)"), and panel beating
 * becomes a Body & Painting service at 0, priced by the damage each time.
 */
return new class extends Migration
{
    private const SUFFIX = '/\s*\((?:workshop|spray booth), (?:our painter|outside painter|garage charge)\)$/u';

    public function up(): void
    {
        foreach (['job_card_items', 'invoice_items', 'insurance_document_items'] as $table) {
            DB::table($table)->where('description', 'like', 'Painting%(%)')->orderBy('id')
                ->each(function ($row) use ($table) {
                    $clean = preg_replace(self::SUFFIX, '', $row->description);
                    if ($clean !== $row->description) {
                        DB::table($table)->where('id', $row->id)->update(['description' => $clean]);
                    }
                });
        }
        DB::table('services')->where('name', 'Panel Beating')
            ->update(['rate' => 0, 'pricing' => 'fixed', 'est_hours' => 0, 'category' => 'Body & Painting']);
    }

    public function down(): void
    {
        // the old wording is not put back
    }
};
