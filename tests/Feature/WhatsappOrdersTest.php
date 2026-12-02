<?php

namespace Tests\Feature;

use App\Livewire\Pos\Index as Pos;
use App\Livewire\Whatsapp\Index;
use App\Models\Invoice;
use App\Models\Part;
use App\Models\User;
use App\Models\WhatsappEnquiry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WhatsappOrdersTest extends TestCase
{
    use RefreshDatabase;

    private function part(): Part
    {
        $p = Part::create(['sku' => 'PRT-0077', 'name' => 'Atlantic 5W-30 5L', 'category' => 'Lubricants', 'unit' => 'Pcs',
            'purchase_price' => 100000, 'selling_price' => 150000, 'is_active' => true, 'show_online' => true]);
        $p->forceFill(['stock_qty' => 6])->save();

        return $p;
    }

    public function test_tap_on_website_becomes_an_enquiry_and_repeat_taps_merge(): void
    {
        $this->seed();
        config(['ajluxe.launch_at' => null]);
        $p = $this->part();

        $this->withCredentials()->withCookie(config('session.cookie'), \Illuminate\Support\Str::random(40));     // one browser
        $this->postJson(route('shop.whatsapp.tap'), ['part' => $p->id, 'qty' => 1])->assertNoContent();
        $this->postJson(route('shop.whatsapp.tap'), ['part' => $p->id, 'qty' => 2])->assertNoContent();     // same visitor
        $this->assertSame(1, WhatsappEnquiry::count());
        $e = WhatsappEnquiry::first();
        $this->assertEquals(2, (float) $e->qty);
        $this->assertEquals(150000, (float) $e->unit_price);
        $this->assertSame('new', $e->status);

        // hidden parts are ignored
        $p->update(['show_online' => false]);
        $this->postJson(route('shop.whatsapp.tap'), ['part' => $p->id])->assertNoContent();
        $this->assertSame(1, WhatsappEnquiry::count());
    }

    public function test_staff_sell_the_enquiry_in_pos_and_it_shows_as_a_whatsapp_sale(): void
    {
        $this->seed();
        $p = $this->part();
        $e = WhatsappEnquiry::create(['part_id' => $p->id, 'part_name' => $p->name, 'qty' => 2, 'unit_price' => 150000, 'status' => 'new']);
        $this->actingAs(User::factory()->role(User::MANAGER)->create());

        $this->get(route('whatsapp.index'))->assertOk()->assertSee('Atlantic 5W-30 5L')->assertSee('Sell in POS');

        Livewire::withQueryParams(['enquiry' => $e->id])->test(Pos::class)
            ->assertSet('enquiryId', $e->id)->assertSet('sold_via', 'whatsapp')
            ->assertSet('cart.'.$p->id.'.qty', 2.0)
            ->call('checkout')->assertHasNoErrors();

        $inv = Invoice::latest('id')->first();
        $this->assertSame('whatsapp', $inv->sold_via);
        $this->assertEquals(300000, (float) $inv->grand_total);
        $this->assertSame('sold', $e->fresh()->status);
        $this->assertSame($inv->id, $e->fresh()->invoice_id);
        $this->assertEquals(4, (float) $p->fresh()->stock_qty);

        $this->get(route('invoices.show', $inv))->assertSee('WhatsApp order');
        Livewire::test(Index::class)->assertViewHas('stats', fn ($s) => $s['sales'] === 1 && $s['value'] === 300000.0 && $s['new'] === 0);
        Livewire::test(\App\Livewire\Invoices\Index::class)->set('kind', 'whatsapp')->assertSee($inv->number);
    }

    public function test_no_sale_and_reopen_and_walk_in_sales_stay_unmarked(): void
    {
        $this->seed();
        $p = $this->part();
        $e = WhatsappEnquiry::create(['part_id' => $p->id, 'part_name' => $p->name, 'qty' => 1, 'unit_price' => 150000, 'status' => 'new']);
        $this->actingAs(User::factory()->role(User::MANAGER)->create());

        Livewire::test(Index::class)->call('noSale', $e->id);
        $this->assertSame('no_sale', $e->fresh()->status);
        Livewire::test(Index::class)->call('reopen', $e->id);
        $this->assertSame('new', $e->fresh()->status);

        Livewire::test(Pos::class)->call('add', $p->id)->call('checkout')->assertHasNoErrors();
        $this->assertNull(Invoice::latest('id')->value('sold_via'));
        Livewire::test(Pos::class)->call('add', $p->id)->set('sold_via', 'phone')->call('checkout')->assertHasNoErrors();
        $this->assertSame('phone', Invoice::latest('id')->value('sold_via'));
        $before = (float) $p->fresh()->stock_qty;
        Livewire::test(Pos::class)->call('add', $p->id)->set('sold_via', 'garage')->assertSee('Write the job card number')
            ->call('checkout')->assertHasNoErrors();
        $inv = Invoice::latest('id')->first();
        $this->assertSame('garage', $inv->sold_via);
        $this->assertSame('Garage (job card)', $inv->soldViaLabel());
        $this->assertEquals($before - 1, (float) $p->fresh()->stock_qty);    // the POS takes the stock, once
        Livewire::test(Pos::class)->call('add', $p->id)->set('sold_via', 'hacker')->call('checkout')->assertHasErrors('sold_via');
    }
}
