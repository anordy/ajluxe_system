<?php

use App\Models\JobCard;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Parts on job cards are for reference only from now on: the shop sells them to the garage at the POS
 * ("Order came from: Garage"), so the job card no longer moves stock. Lines added before this that did take
 * parts out of stock are marked, so removing them or cancelling the job still puts those parts back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_card_items', function (Blueprint $t) {
            $t->boolean('took_stock')->default(false)->after('stock_cost');
        });
        $morph = (new JobCard)->getMorphClass();
        DB::table('job_card_items as i')->where('i.type', 'part')->whereNotNull('i.part_id')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('stock_movements as m')
                ->where('m.type', 'job')->where('m.qty_out', '>', 0)->where('m.reference_type', $morph)
                ->whereColumn('m.reference_id', 'i.job_card_id')->whereColumn('m.part_id', 'i.part_id'))
            ->update(['took_stock' => true]);
    }

    public function down(): void
    {
        Schema::table('job_card_items', fn (Blueprint $t) => $t->dropColumn('took_stock'));
    }
};
