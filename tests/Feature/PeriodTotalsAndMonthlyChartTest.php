<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Invoices\Index as Invoices;
use App\Models\Part;
use App\Models\User;
use App\Services\SalesManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/** Invoices & Payments: today / week / month / year to date. Dashboard: profit and sales month by month. */
class PeriodTotalsAndMonthlyChartTest extends TestCase
{
    use RefreshDatabase;

    public function test_to_date_totals_and_monthly_profit(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::ADMIN)->create());
        $part = Part::create(['sku' => 'P-1', 'name' => 'Brake pads', 'category' => 'Brakes', 'unit' => 'Pcs', 'purchase_price' => 60000, 'selling_price' => 100000, 'is_active' => true]);
        $part->forceFill(['stock_qty' => 50])->save();
        $sell = fn () => app(SalesManager::class)->createCounterSale([['part_id' => $part->id, 'qty' => 1, 'rate' => 100000]], ['paid' => 100000, 'mode' => 'Cash']);

        // Wednesday 9 December 2026; sales on 2 Jan, 3 Nov, 1 Dec, Mon 7 Dec, today
        foreach (['2026-01-02', '2026-11-03', '2026-12-01', '2026-12-07', '2026-12-09'] as $d) {
            $this->travelTo($d.' 10:00');
            $sell();
        }

        $periods = Livewire::test(Invoices::class)->viewData('periods');
        $this->assertEquals(100000, $periods['Today']['in']);
        $this->assertEquals(200000, $periods['Week to date']['in']);     // Monday 7 + today
        $this->assertEquals(300000, $periods['Month to date']['in']);
        $this->assertEquals(500000, $periods['Year to date']['in']);
        $this->assertEquals(500000, $periods['Year to date']['sold']);
        Livewire::test(Invoices::class)->assertSee('Week to date')->assertSee('Month to date')->assertSee('Year to date');

        Cache::flush();
        $m = Dashboard::monthly();
        $this->assertCount(12, $m['profit']);
        $this->assertSame('January 2026', $m['profit'][0]['label']);
        $this->assertSame('December 2026 (so far)', $m['profit'][11]['label']);
        $this->assertEquals(40000, $m['profit'][0]['spares']);           // 1 sale × 40,000
        $this->assertEquals(40000, $m['profit'][10]['all']);             // November: 1 sale
        $this->assertEquals(120000, $m['profit'][11]['spares']);
        $this->assertEquals(300000, $m['sales'][11]['spares']);
        $this->assertEquals(0, $m['profit'][11]['garage']);

        Livewire::test(Dashboard::class)->assertSee('Profit month by month')->assertSee('December 2026 (so far)');
        // garage-only view of the chart
        $this->assertSame(['label', 'short', 'garage'], array_keys(Dashboard::monthly(true)['profit'][0]));
    }
}
