<?php

namespace Tests\Feature;

use App\Livewire\JobCards\Show;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\JobCardManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A saved and invoiced job card can still be corrected by a manager; the invoice follows. */
class JobCardEditAfterInvoiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_edits_an_invoiced_job_and_the_invoice_follows(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $c = Customer::create(['code' => 'CUS-1', 'name' => 'Mgosi', 'type' => 'Individual', 'is_active' => true]);
        $v = Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 426 EJE', 'make' => 'Subaru']);
        $part = Part::create(['sku' => 'P-1', 'name' => 'Oil filter', 'category' => 'Filters', 'unit' => 'Pcs', 'purchase_price' => 5000, 'selling_price' => 10000, 'is_active' => true]);
        $part->forceFill(['stock_qty' => 10])->save();
        $m = app(JobCardManager::class);
        $job = $m->create(['customer_id' => $c->id, 'vehicle_id' => $v->id, 'complaints' => 'Service', 'priority' => 'Normal']);
        $m->addItem($job, ['type' => 'service', 'description' => 'Labour', 'qty' => 1, 'rate' => 50000]);
        $m->addItem($job, ['type' => 'part', 'part_id' => $part->id, 'description' => 'Oil filter', 'qty' => 1, 'rate' => 10000]);
        $inv = $m->generateInvoice($job->fresh());
        $this->assertEquals(60000, (float) $inv->grand_total);

        // manager: add a part after invoicing
        $m->addItem($job->fresh(), ['type' => 'part', 'part_id' => $part->id, 'description' => 'Oil filter', 'qty' => 1, 'rate' => 10000]);
        $inv->refresh();
        $this->assertEquals(70000, (float) $inv->grand_total);
        $this->assertSame(3, $inv->items()->count());
        $this->assertEquals(8, (float) $part->fresh()->stock_qty);
        Livewire::test(Show::class, ['jobCard' => $job->fresh()])->assertSee('You can still change it');

        // a payment of 65,000, then trying to bring the total below it is refused
        $m->recordPayment(null, $inv, 65000, 'Cash');
        $labour = $job->items()->where('description', 'Labour')->first();
        try {
            $m->updateItem($labour, ['rate' => 40000]);
            $this->fail('should refuse a total below what was paid');
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->assertStringContainsString('Undo the payment first', $e->getMessage());
        }
        $this->assertEquals(70000, (float) $inv->fresh()->grand_total);
        $this->assertEquals(50000, (float) $labour->fresh()->rate);            // rolled back

        // staff without "edit sales" cannot change an invoiced job
        $this->actingAs(User::factory()->role(User::STAFF)->create());
        $this->assertFalse($job->fresh()->isEditable());
        $this->expectException(\App\Exceptions\BusinessRuleException::class);
        $m->updateItem($labour->fresh(), ['rate' => 80000]);
    }
}
