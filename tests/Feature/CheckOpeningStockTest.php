<?php

namespace Tests\Feature;

use App\Models\Part;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** stock:check-opening finds stock added twice after the old-system import and reverses only what you choose. */
class CheckOpeningStockTest extends TestCase
{
    use RefreshDatabase;

    private function part(string $sku, string $name, ?string $oem = null): Part
    {
        return Part::create(['sku' => $sku, 'name' => $name, 'oem_no' => $oem, 'category' => 'Filters', 'unit' => 'Pcs',
            'purchase_price' => 10000, 'selling_price' => 20000, 'is_active' => true]);
    }

    public function test_report_then_reverse_chosen_double_entries(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::ADMIN)->create());

        // 1. imported 10, later "opening stock" of 10 added again → likely double
        $oil = $this->part('P-OIL', 'Oil filter Subaru');
        StockMovement::record($oil, 'opening', in: 10, note: 'Opening stock (old system)');
        StockMovement::record($oil, 'counter_sale', out: 2);
        $dupOpen = StockMovement::record($oil, 'opening', in: 10, note: 'Opening stock');
        // 2. imported 5, adjustment "+3 old system" → to check by hand
        $pad = $this->part('P-PAD', 'Brake pads');
        StockMovement::record($pad, 'opening', in: 5, note: 'Opening stock (old system)');
        $adj = StockMovement::record($pad, 'adjustment', in: 3, note: 'old system stock');
        // 3. a normal purchase is never flagged
        StockMovement::record($pad, 'purchase', in: 4, note: 'PO-1');
        // 4. the same part created again with its own opening stock (same OEM no.)
        $belt = $this->part('P-BELT', 'Fan belt', '13028-AA');
        StockMovement::record($belt, 'opening', in: 2, note: 'Opening stock (old system)');
        $twin = $this->part('PRT-00999', 'Fan belt Forester', '13028AA');
        $twinOpen = StockMovement::record($twin, 'opening', in: 2, note: 'Opening stock');
        // 5. a brand new part with its own stock is fine
        $new = $this->part('PRT-01000', 'Wiper blade 22"');
        StockMovement::record($new, 'opening', in: 6, note: 'Opening stock');

        $this->artisan('stock:check-opening')
            ->expectsOutputToContain('3 entries to review (2 likely, 1 to check by hand)')
            ->expectsOutputToContain('Nothing was changed')
            ->assertSuccessful();
        $this->assertEquals(18, (float) $oil->fresh()->stock_qty);     // report changes nothing

        // reverse only the likely ones
        $this->artisan('stock:check-opening', ['--fix' => 'likely', '--force' => true])->assertSuccessful();
        $this->assertEquals(8, (float) $oil->fresh()->stock_qty);      // 10 − 2 sold
        $this->assertEquals(0, (float) $twin->fresh()->stock_qty);
        $this->assertEquals(12, (float) $pad->fresh()->stock_qty);     // "check" one left alone
        $this->assertSame(1, StockMovement::where('note', 'like', "Reversed double entry: movement #{$dupOpen->id} %")->count());
        $this->assertSame(6, StockMovement::where('type', 'opening')->count());   // nothing deleted

        // the reversed ones no longer show; the hand-check one can be fixed by its id
        $this->artisan('stock:check-opening')->expectsOutputToContain('1 entries to review')->assertSuccessful();
        $this->artisan('stock:check-opening', ['--fix' => (string) $adj->id, '--force' => true])->assertSuccessful();
        $this->assertEquals(9, (float) $pad->fresh()->stock_qty);
        $this->artisan('stock:check-opening')->expectsOutputToContain('No double entries found')->assertSuccessful();
        $this->assertEquals(6, (float) $new->fresh()->stock_qty);
    }

    public function test_never_takes_stock_below_zero(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::ADMIN)->create());
        $p = $this->part('P-1', 'Spark plug');
        StockMovement::record($p, 'opening', in: 4, note: 'Opening stock (old system)');
        $dup = StockMovement::record($p, 'opening', in: 4, note: 'Opening stock');
        StockMovement::record($p, 'counter_sale', out: 7);                // 1 left

        $this->artisan('stock:check-opening', ['--fix' => (string) $dup->id, '--force' => true])
            ->expectsOutputToContain('only 1 of 4 left in stock')->assertSuccessful();
        $this->assertEquals(0, (float) $p->fresh()->stock_qty);
    }
}
