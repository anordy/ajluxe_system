<?php

namespace Tests\Feature;

use App\Livewire\Insurance\Form;
use App\Livewire\Insurance\Index;
use App\Models\InsuranceDocument as Doc;
use App\Models\User;
use App\Support\Permissions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** What we pay for an insurance job is kept with it, shows the profit, and is never printed. */
class InsuranceCostProfitTest extends TestCase
{
    use RefreshDatabase;

    private function makeProforma(): Doc
    {
        Livewire::test(Form::class)
            ->set('insurer_name', 'CRDB Insurance')->set('vehicle_reg', 'T 426 EJE')
            ->set('labour_charge', '300000')->set('vat_rate', '18')
            ->set('lines', [
                ['description' => 'Front bumper complete', 'qty' => '1', 'rate' => '3230000', 'cost' => '2100000'],
                ['description' => 'Front headlight', 'qty' => '2', 'rate' => '1075000', 'cost' => '700000'],
            ])
            ->set('labour_cost', '150000')
            ->assertSee('My cost / unit')
            ->assertSee('Profit')
            // insurer pays 3,230,000 + 2,150,000 + 300,000 = 5,680,000 before VAT; we pay 2,100,000 + 1,400,000 + 150,000 = 3,650,000
            ->assertSee('2,030,000')
            ->call('save')->assertHasNoErrors();

        return Doc::latest('id')->first();
    }

    public function test_costs_are_saved_and_profit_excludes_vat(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $doc = $this->makeProforma();

        $this->assertEquals(3650000, (float) $doc->cost_total);
        $this->assertEquals(150000, (float) $doc->labour_cost);
        $this->assertEquals(700000, (float) $doc->items[1]->cost);
        $this->assertEquals(2030000, $doc->profit());

        Livewire::test(Index::class)->assertSee('2,030,000')->assertSee('expected');   // a proforma's profit is only expected: the tax invoice's counts
    }

    public function test_costs_never_appear_on_the_print(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $doc = $this->makeProforma();

        $this->get(route('print.insurance', $doc))->assertOk()
            ->assertSee('Front bumper complete')
            ->assertDontSee('3,650,000')->assertDontSee('2,030,000')->assertDontSee('2,100,000')->assertDontSee('700,000')
            ->assertDontSee('Profit')->assertDontSee('cost');
    }

    public function test_tax_invoice_from_proforma_keeps_the_costs(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $pf = $this->makeProforma();

        Livewire::withQueryParams(['from' => $pf->id])->test(Form::class)
            ->assertSet('labour_cost', '150000')->assertSet('lines.0.cost', '2100000')
            ->call('save')->assertHasNoErrors();
        $this->assertEquals(3650000, (float) Doc::where('type', Doc::INVOICE)->first()->cost_total);
    }

    public function test_user_without_cost_rights_does_not_see_costs_and_does_not_wipe_them(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $doc = $this->makeProforma();

        // staff given insurance only
        $byRole = [];
        foreach (Permissions::EDITABLE as $role) {
            $byRole[$role] = array_keys(array_filter(Permissions::ALL, fn ($p) => in_array($role, $p[2], true)));
        }
        $byRole[User::STAFF][] = 'insurance';
        Permissions::save($byRole);

        $this->actingAs(User::factory()->role(User::STAFF)->create());
        Livewire::withQueryParams([])->test(Form::class, ['insurance' => $doc])
            ->assertDontSee('My cost / unit')->assertDontSee('2,100,000')->assertSet('lines.0.cost', '')
            ->set('lines.1.rate', '1100000')
            ->call('save')->assertHasNoErrors();

        $doc->refresh();
        $this->assertEquals(3650000, (float) $doc->cost_total);      // costs kept
        Livewire::test(Index::class)->assertDontSee('3,650,000');
    }
}
