<?php

namespace Tests\Feature;

use App\Livewire\JobCards\Create;
use App\Livewire\JobCards\Show;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\JobCardManager;
use App\Services\Reports;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A labour charge on the job card: one amount like the discount, its own line in the printed totals, labour in reports. */
class JobLabourChargeTest extends TestCase
{
    use RefreshDatabase;

    public function test_labour_charge_on_creation_job_card_prints_and_reports(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $c = Customer::create(['code' => 'CUS-1', 'name' => 'Juventus Christopher', 'type' => 'Individual', 'is_active' => true]);
        $v = Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 343 ENU', 'make' => 'Mitsubishi', 'model' => 'Outlander']);

        // set on creation
        Livewire::test(Create::class)->set('customer_id', $c->id)->set('vehicle_id', $v->id)
            ->set('complaints', 'Lens, car painting')->set('labour_charge', '150000')->call('save')->assertHasNoErrors();
        $job = JobCard::latest('id')->first();
        $this->assertEquals(150000, (float) $job->labour_charge);
        $this->assertEquals(150000, (float) $job->grand_total);

        $m = app(JobCardManager::class);
        $m->addItem($job, ['type' => 'other', 'description' => 'LHS Headlight', 'qty' => 1, 'rate' => 250000, 'cost' => 200000]);

        // changed next to the discount
        Livewire::test(Show::class, ['jobCard' => $job->fresh()])
            ->assertSet('labourCharge', '150000')
            ->set('labourCharge', '200000')->set('discount', '10')->call('saveTotals')->assertHasNoErrors()
            ->assertSee('Labour charge')->assertSee('Parts &amp; services', false);
        $job->refresh();
        $this->assertEquals(450000, (float) $job->subtotal);                 // 250,000 + 200,000
        $this->assertEquals(45000, (float) $job->discount);
        $this->assertEquals(405000, (float) $job->grand_total);
        $this->assertEquals(405000 - 200000, $job->profit());

        // proforma: the headlight in the lines, labour charge in the totals only
        $html = $this->get(route('print.proforma', $job))->assertOk()->getContent();
        $this->assertStringContainsString('LHS Headlight', $html);
        $this->assertMatchesRegularExpression('/Parts &amp; services<\/td><td>TZS\s*250,000/', $html);
        $this->assertMatchesRegularExpression('/Labour charge<\/td><td>TZS\s*200,000/', $html);
        $this->assertSame(1, substr_count($html, 'Labour charge'));

        // invoice: one labour-charge line, counted as labour in reports
        $inv = $m->generateInvoice($job->fresh());
        $this->assertEquals(405000, (float) $inv->grand_total);
        $this->assertSame(1, $inv->items()->where('is_labour_charge', true)->count());
        $html = $this->get(route('print.invoice', $inv))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'Labour charge'));
        $sales = app(Reports::class)->sales(today()->toDateString(), today()->toDateString(), 'garage');
        $this->assertEquals(200000, $sales['garage']['labour']);

        // changing it after invoicing updates the invoice
        $m->setDiscountAndTax($job->fresh(), 0, 0, 100000);
        $this->assertEquals(350000, (float) $inv->fresh()->grand_total);
        $this->assertEquals(100000, (float) $inv->items()->where('is_labour_charge', true)->value('amount'));
    }
}
