<?php

namespace Tests\Feature;

use App\Livewire\Reports\Index as ReportsScreen;
use App\Models\Customer;
use App\Models\JobCard;
use App\Models\Part;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\JobCardManager;
use App\Services\Reports;
use App\Services\SalesManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Garage and spare parts are reported on their own. A garage job counts in the month the car came in,
 * a spare parts sale in the month it was sold; payments count on the day they are paid.
 */
class ReportsByBusinessAndDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_garage_job_counts_when_the_car_came_in_and_payment_when_paid(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::ADMIN)->create());
        $m = app(JobCardManager::class);
        $c = Customer::create(['code' => 'CUS-1', 'name' => 'Mgosi', 'type' => 'Individual', 'is_active' => true]);
        $v = Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 426 EJE', 'make' => 'Subaru']);
        $part = Part::create(['sku' => 'P-1', 'name' => 'Oil filter', 'category' => 'Filters', 'unit' => 'Pcs', 'purchase_price' => 5000, 'selling_price' => 10000, 'is_active' => true]);
        $part->forceFill(['stock_qty' => 10])->save();

        // car comes in on 28 November, invoiced 3 December, paid 5 January
        $this->travelTo('2026-11-28 09:00');
        $job = $m->create(['customer_id' => $c->id, 'vehicle_id' => $v->id, 'complaints' => 'Service', 'priority' => 'Normal']);
        $m->addItem($job, ['type' => 'service', 'description' => 'Labour', 'qty' => 1, 'rate' => 100000]);
        // the shop sells a part over the counter the same day
        app(SalesManager::class)->createCounterSale([['part_id' => $part->id, 'qty' => 1, 'rate' => 10000]], ['paid' => 10000, 'mode' => 'Cash']);
        $this->travelTo('2026-12-03 15:00');
        $inv = $m->generateInvoice($job->fresh());
        $this->assertSame('2026-12-03', $inv->date->toDateString());        // printed invoice date unchanged
        $this->assertSame('2026-11-28', $inv->fresh()->sale_date->toDateString());
        $this->travelTo('2027-01-05 10:00');
        $m->recordPayment(null, $inv, 100000, 'Cash');

        $r = app(Reports::class);
        // November: the garage job (unpaid at the time is still its sale) and the spare part
        $nov = $r->sales('2026-11-01', '2026-11-30', 'garage');
        $this->assertEquals(100000, $nov['total']);
        $this->assertEquals(0, $r->sales('2026-12-01', '2026-12-31', 'garage')['total']);
        $this->assertEquals(10000, $r->sales('2026-11-01', '2026-11-30', 'spares')['total']);
        $this->assertEquals(110000, $r->sales('2026-11-01', '2026-11-30', 'all')['total']);

        $p = $r->profit('2026-11-01', '2026-11-30');
        $this->assertEquals(100000, Reports::profitFor($p, 'garage')['profit']);
        $this->assertEquals(5000, Reports::profitFor($p, 'spares')['profit']);
        $this->assertEquals(0, Reports::profitFor($r->profit('2026-12-01', '2026-12-31'), 'garage')['profit']);

        // the money is counted in January, under the garage only
        $this->assertEquals(100000, $r->payments('2027-01-01', '2027-01-31', 'garage')['totalIn']);
        $this->assertEquals(0, $r->payments('2027-01-01', '2027-01-31', 'spares')['totalIn']);
        $this->assertEquals(0, $r->payments('2026-11-01', '2026-12-31', 'garage')['totalIn']);
        $this->assertEquals(10000, $r->payments('2026-11-01', '2026-11-30', 'spares')['totalIn']);

        // changing the day the car came in moves the job in reports
        $job->fresh()->update(['received_at' => '2026-10-30 08:00']);
        $this->assertSame('2026-10-30', $inv->fresh()->sale_date->toDateString());
        $this->assertEquals(100000, $r->sales('2026-10-01', '2026-10-31', 'garage')['total']);
    }

    public function test_debt_ages_from_the_day_the_car_came_in_and_screens_split(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::ADMIN)->create());
        $m = app(JobCardManager::class);
        $c = Customer::create(['code' => 'CUS-1', 'name' => 'Juma', 'type' => 'Individual', 'is_active' => true]);
        $v = Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 111 AAA', 'make' => 'Toyota']);
        $this->travelTo(now()->subDays(45));
        $job = $m->create(['customer_id' => $c->id, 'vehicle_id' => $v->id, 'complaints' => 'Brakes', 'priority' => 'Normal']);
        $m->addItem($job, ['type' => 'service', 'description' => 'Brakes', 'qty' => 1, 'rate' => 80000]);
        $this->travelBack();
        $m->generateInvoice($job->fresh());                                 // invoiced today, car came in 45 days ago

        $rec = app(Reports::class)->receivables('garage');
        $this->assertEquals(80000, $rec['totals']['d60']);
        $this->assertEquals(0, $rec['totals']['d30']);
        $this->assertSame([], app(Reports::class)->receivables('spares')['rows']);

        Livewire::test(ReportsScreen::class)->assertSet('business', 'garage')->assertSee('Mechanics')
            ->set('business', 'spares')->assertSee('Stock')->assertDontSee('Mechanics')
            ->set('report', 'profit')->assertSee('the part was sold')
            ->set('business', 'garage')->assertSee('the car came in');
        $this->get('/reports/export/sales?business=spares&from='.today()->subMonth()->toDateString().'&to='.today()->toDateString())->assertOk();
    }
}
