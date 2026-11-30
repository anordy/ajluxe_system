<?php

namespace Tests\Feature;

use App\Livewire\Sales\Show;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\User;
use App\Services\SalesManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A sale's items can be corrected in place: stock moves by the difference and money is settled. */
class SaleEditTest extends TestCase
{
    use RefreshDatabase;

    private function part(string $sku, float $cost, float $price, float $stock = 10): Part
    {
        $p = Part::create(['sku' => $sku, 'name' => 'Part '.$sku, 'category' => 'Car Parts', 'unit' => 'Pcs',
            'purchase_price' => $cost, 'selling_price' => $price, 'is_active' => true]);
        $p->forceFill(['stock_qty' => $stock])->save();

        return $p;
    }

    public function test_manager_fixes_price_and_qty_removes_and_adds_lines(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $oil = $this->part('OIL', 100000, 150000);
        $flt = $this->part('FLT', 6000, 10000);
        $air = $this->part('AIR', 15000, 25000);
        $c = Customer::create(['code' => 'CUS-9', 'name' => 'Mgosi', 'type' => 'Individual', 'phone' => '0710000000']);
        $inv = app(SalesManager::class)->createCounterSale([
            ['part_id' => $oil->id, 'qty' => 1, 'rate' => 150000],
            ['part_id' => $flt->id, 'qty' => 1, 'rate' => 10000],
        ], ['customer_id' => $c->id, 'paid' => 100000, 'mode' => 'Cash']);
        [$oilLine, $fltLine] = $inv->items->all();

        Livewire::test(Show::class, ['invoice' => $inv])
            ->call('startEdit')->assertSet('editing', true)->assertSee('Edit items')
            ->set('lines.0.rate', '140000')       // wrong price
            ->set('lines.0.qty', '2')             // took two
            ->call('removeLine', 1)               // filter not taken
            ->set('partSearch', 'AIR')->assertSee('Part AIR')
            ->call('addPart', $air->id)
            ->set('editReason', 'wrong price; took 2 oils and an air filter')
            ->call('saveEdit')->assertHasNoErrors()->assertSet('editing', false);

        $inv->refresh();
        $this->assertEquals(2 * 140000 + 25000, (float) $inv->grand_total);
        $this->assertEquals(100000, (float) $inv->paid);
        $this->assertEquals(205000, (float) $inv->balance);
        $this->assertSame(Invoice::PARTIAL, $inv->status);
        $this->assertSame(2, $inv->items()->count());
        $this->assertEquals(2, (float) $oilLine->fresh()->qty);
        $this->assertEquals(200000, (float) $oilLine->fresh()->cost);     // cost follows qty at the original unit cost
        $this->assertNull($fltLine->fresh());

        // stock moved only by the difference
        $this->assertEquals(8, (float) $oil->fresh()->stock_qty);
        $this->assertEquals(10, (float) $flt->fresh()->stock_qty);
        $this->assertEquals(9, (float) $air->fresh()->stock_qty);
        $this->assertTrue(AuditLog::where('action', 'SALE_EDIT')->where('record', $inv->number)->exists());
    }

    public function test_lower_total_than_paid_records_a_refund(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $p = $this->part('X1', 5000, 20000);
        $inv = app(SalesManager::class)->createCounterSale([['part_id' => $p->id, 'qty' => 2, 'rate' => 20000]], ['paid' => 40000, 'mode' => 'Cash']);
        $item = $inv->items()->first();

        $r = app(SalesManager::class)->editCounterSale($inv, [['item_id' => $item->id, 'qty' => 1, 'rate' => 20000]], ['reason' => 'took one', 'mode' => 'M-Pesa']);

        $this->assertEquals(20000, $r['refund']);
        $inv->refresh();
        $this->assertEquals(20000, (float) $inv->grand_total);
        $this->assertEquals(20000, (float) $inv->paid);
        $this->assertSame(Invoice::PAID, $inv->status);
        $this->assertEquals(-20000, (float) $inv->payments()->where('amount', '<', 0)->value('amount'));
        $this->assertSame('M-Pesa', $inv->payments()->where('amount', '<', 0)->value('mode'));
        $this->assertEquals(9, (float) $p->fresh()->stock_qty);
    }

    public function test_walk_in_must_pay_the_extra_now(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $p = $this->part('W1', 5000, 10000);
        $inv = app(SalesManager::class)->createCounterSale([['part_id' => $p->id, 'qty' => 1, 'rate' => 10000]], ['paid' => 10000, 'mode' => 'Cash']);

        $r = app(SalesManager::class)->editCounterSale($inv, [['item_id' => $inv->items()->value('id'), 'qty' => 3, 'rate' => 10000]], ['reason' => 'took 3', 'mode' => 'Cash']);

        $this->assertEquals(20000, $r['collected']);
        $this->assertSame(Invoice::PAID, $inv->fresh()->status);
        $this->assertEquals(7, (float) $p->fresh()->stock_qty);
    }

    public function test_not_enough_stock_and_blocked_cases(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $p = $this->part('S1', 5000, 10000, 2);
        $sales = app(SalesManager::class);
        $inv = $sales->createCounterSale([['part_id' => $p->id, 'qty' => 1, 'rate' => 10000]], ['paid' => 10000, 'mode' => 'Cash']);
        $item = $inv->items()->first();

        try {
            $sales->editCounterSale($inv, [['item_id' => $item->id, 'qty' => 5, 'rate' => 10000]], ['reason' => 'x']);
            $this->fail('should not sell more than stock');
        } catch (\App\Exceptions\BusinessRuleException $e) {
            $this->assertStringContainsString('Not enough stock', $e->getMessage());
        }
        $this->assertEquals(1, (float) $p->fresh()->stock_qty);        // nothing changed
        $this->assertEquals(10000, (float) $inv->fresh()->grand_total);

        $sales->voidCounterSale($inv, 'test');
        $this->assertNotNull($sales->editBlocker($inv->fresh()));

        // staff cannot edit
        $inv2 = $sales->createCounterSale([['part_id' => $p->id, 'qty' => 1, 'rate' => 10000]], ['paid' => 10000, 'mode' => 'Cash']);
        $this->actingAs(User::factory()->role(User::STAFF)->create());
        $this->get(route('invoices.show', $inv2))->assertOk()->assertDontSee('Edit items');
        Livewire::test(Show::class, ['invoice' => $inv2])->call('startEdit')->assertForbidden();
    }

    public function test_more_of_a_supplier_part_is_bought_from_the_supplier(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $sup = \App\Models\Supplier::create(['code' => 'SUP-5', 'name' => 'Jirani Spares', 'is_active' => true]);
        $p = $this->part('SRC', 30000, 45000, 0);
        $p->forceFill(['sourced' => true, 'source_supplier_id' => $sup->id])->save();
        $sales = app(SalesManager::class);
        $inv = $sales->createCounterSale([['part_id' => $p->id, 'qty' => 1, 'rate' => 45000]], ['paid' => 45000, 'mode' => 'Cash']);
        $this->assertEquals(1, \App\Models\PurchaseOrder::count());

        $sales->editCounterSale($inv, [['item_id' => $inv->items()->value('id'), 'qty' => 3, 'rate' => 45000]], ['reason' => 'took 3', 'mode' => 'Cash']);

        $this->assertEquals(2, \App\Models\PurchaseOrder::count());              // the 2 extra bought from the supplier
        $this->assertEquals(3, (float) $inv->items()->value('sourced_qty'));
        $this->assertEquals(0, (float) $p->fresh()->stock_qty);
        $this->assertSame(Invoice::PAID, $inv->fresh()->status);
    }
}
