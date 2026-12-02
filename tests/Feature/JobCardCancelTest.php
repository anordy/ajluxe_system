<?php

namespace Tests\Feature;

use App\Livewire\JobCards\Show;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\JobCardManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Any job card can be cancelled (invoiced, paid or delivered by admin / manager); its history stays. */
class JobCardCancelTest extends TestCase
{
    use RefreshDatabase;

    private function deliveredPaidJob(): array
    {
        $c = Customer::create(['code' => 'CUS-1', 'name' => 'Mgosi', 'type' => 'Individual', 'is_active' => true]);
        $v = Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 340 EHH', 'make' => 'Subaru']);
        $part = Part::create(['sku' => 'P-1', 'name' => 'Oil filter', 'category' => 'Filters', 'unit' => 'Pcs', 'purchase_price' => 5000, 'selling_price' => 10000, 'is_active' => true]);
        $part->forceFill(['stock_qty' => 10])->save();
        $m = app(JobCardManager::class);
        $job = $m->create(['customer_id' => $c->id, 'vehicle_id' => $v->id, 'complaints' => 'Service', 'priority' => 'Normal']);
        $m->recordPayment($job, null, 20000, 'Cash', null, 'Advance');
        $m->addItem($job, ['type' => 'service', 'description' => 'Labour', 'qty' => 1, 'rate' => 50000]);
        $m->addItem($job, ['type' => 'part', 'part_id' => $part->id, 'description' => 'Oil filter', 'qty' => 2, 'rate' => 10000]);
        $inv = $m->generateInvoice($job->fresh());
        $m->recordPayment(null, $inv, 50000, 'M-Pesa');
        $m->changeStatus($job->fresh(), JobCard::DELIVERED);

        return [$m, $job->fresh(), $inv->fresh(), $part];
    }

    public function test_manager_cancels_a_delivered_paid_job_and_history_stays(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        [$m, $job, $inv, $part] = $this->deliveredPaidJob();
        $this->assertEquals(10, (float) $part->fresh()->stock_qty);                  // reference only
        // an older line that did take stock
        \App\Models\StockMovement::record($part, 'job', out: 1, unitCost: 5000, reference: $job, referenceNo: $job->number);
        $job->items()->where('type', 'part')->update(['took_stock' => true, 'qty' => 1]);
        $this->assertEquals(9, (float) $part->fresh()->stock_qty);

        Livewire::test(Show::class, ['jobCard' => $job])
            ->assertSee('Cancel this job card')
            ->set('showCancel', true)->assertSee('70,000')
            ->set('cancelReason', 'Entered twice by mistake')->call('confirmCancel')->assertHasNoErrors();

        $job->refresh();
        $inv->refresh();
        $this->assertSame(JobCard::CANCELLED, $job->status);
        $this->assertSame(Invoice::CANCELLED, $inv->status);
        $this->assertSame(2, $job->items()->count());                                 // items kept
        $this->assertEquals(10, (float) $part->fresh()->stock_qty);                   // the old line's part back
        $this->assertSame(4, Payment::where('job_card_id', $job->id)->count());       // 2 payments + 2 minus entries
        $this->assertEquals(0, (float) Payment::where('job_card_id', $job->id)->sum('amount'));
        $this->assertStringContainsString('Entered twice by mistake', $job->history()->latest('id')->first()->note);

        Livewire::test(Show::class, ['jobCard' => $job])
            ->assertSee('This job card was cancelled')->assertSee('Entered twice by mistake')->assertSee('Oil filter')
            ->assertDontSee('Cancel this job card');
    }

    public function test_parts_can_stay_out_of_stock(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::ADMIN)->create());
        [$m, $job, $inv, $part] = $this->deliveredPaidJob();
        \App\Models\StockMovement::record($part, 'job', out: 2, unitCost: 5000, reference: $job, referenceNo: $job->number);
        $job->items()->where('type', 'part')->update(['took_stock' => true]);
        Livewire::test(Show::class, ['jobCard' => $job])
            ->assertSee('Return the parts on this job to stock')
            ->set('cancelReason', 'Customer refused to pay')->set('cancelReturnParts', false)->call('confirmCancel')->assertHasNoErrors();
        $this->assertSame(JobCard::CANCELLED, $job->fresh()->status);
        $this->assertEquals(8, (float) $part->fresh()->stock_qty);
    }

    public function test_workshop_manager_can_cancel_only_jobs_without_invoice_or_money(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        [$m, $paidJob] = $this->deliveredPaidJob();
        $c = Customer::first();
        $fresh = $m->create(['customer_id' => $c->id, 'vehicle_id' => Vehicle::first()->id, 'complaints' => 'Check', 'priority' => 'Normal']);

        $this->actingAs(User::factory()->role(User::WORKSHOP)->create());
        Livewire::test(Show::class, ['jobCard' => $paidJob])->assertDontSee('Cancel this job card');
        try {
            $m->cancel($paidJob, 'try');
            $this->fail('should be refused');
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->assertStringContainsString('admin or a manager', $e->getMessage());
        }
        Livewire::test(Show::class, ['jobCard' => $fresh])->assertSee('Cancel this job card')
            ->set('cancelReason', 'Wrong car')->call('confirmCancel')->assertHasNoErrors();
        $this->assertSame(JobCard::CANCELLED, $fresh->fresh()->status);
        $this->assertNotSame(JobCard::CANCELLED, $paidJob->fresh()->status);
    }
}
