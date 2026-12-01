<?php

namespace Tests\Feature;

use App\Livewire\Insurance\Form;
use App\Livewire\Insurance\Index;
use App\Models\InsuranceDocument as Doc;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The T 426 EJE proforma from the hand-written book, made in the system. */
class InsuranceDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private const LINES = [
        ['Front headlight', 2, 1075000], ['Front bumper complete', 1, 3230000], ['Bonnet complete', 1, 1200000],
        ['Left tail light', 1, 450000], ['Madigadi', 1, 420000], ['Radiator (Recta)', 1, 580000], ['Condenser', 1, 260000],
        ['Fan belt', 1, 220000], ['Panel beating', 1, 310000], ['Paints & material', 1, 470000],
    ];

    private function proforma(): Doc
    {
        $lw = Livewire::test(Form::class)
            ->set('insurer_name', 'CRDB Insurance')->set('insurer_address', 'P.O Box 268, Dar es Salaam, Tanzania')
            ->set('claim_no', 'CLM-778')->set('vehicle_reg', 't 426 eje')->set('vehicle', 'Subaru Forester')
            ->set('labour_charge', '365000')->set('vat_rate', '0')
            ->set('lines', array_map(fn ($l) => ['description' => $l[0], 'qty' => (string) $l[1], 'rate' => (string) $l[2]], self::LINES));
        $lw->assertSee('9,290,000')->assertSee('9,655,000');
        $lw->call('save')->assertHasNoErrors()->assertRedirect();

        return Doc::latest('id')->first();
    }

    public function test_proforma_like_the_manual_book_then_tax_invoice_then_paid(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());

        $pf = $this->proforma();
        $this->assertSame('proforma', $pf->type);
        $this->assertStringStartsWith('PF-'.now()->year.'-', $pf->number);
        $this->assertSame('T 426 EJE', $pf->vehicle_reg);
        $this->assertEquals(9290000, (float) $pf->materials_total);
        $this->assertEquals(9655000, (float) $pf->grand_total);
        $this->assertCount(10, $pf->items);

        $this->get(route('print.insurance', $pf))->assertOk()->assertSee('PROFORMA INVOICE')->assertSee('CRDB Insurance')
            ->assertSee('T 426 EJE')->assertSee('Front bumper complete')->assertSee('Labour charge')->assertSee('9,655,000')
            ->assertSee('not a tax invoice');

        Livewire::test(Index::class)->call('setStatus', $pf->id, 'approved');
        $this->assertSame('approved', $pf->fresh()->status);

        // the insurer approved less for the bumper
        $form = Livewire::withQueryParams(['from' => $pf->id])->test(Form::class)
            ->assertSet('type', 'invoice')->assertSet('insurer_name', 'CRDB Insurance')->assertSet('claim_no', 'CLM-778')
            ->set('lines.1.rate', '3000000')->set('vat_rate', '18');
        $form->call('save')->assertHasNoErrors();
        $ti = Doc::where('type', 'invoice')->first();
        $this->assertStringStartsWith('TI-', $ti->number);
        $this->assertSame($pf->id, $ti->proforma_id);
        $this->assertSame('invoiced', $pf->fresh()->status);
        $this->assertSame('unpaid', $ti->status);
        $this->assertEquals(round((9655000 - 230000) * 1.18, 2), (float) $ti->grand_total);
        $this->get(route('print.insurance', $ti))->assertSee('TAX INVOICE')->assertSee($pf->number)->assertSee('VAT 18%');

        // part payment, then the rest
        Livewire::test(Index::class)->call('startPay', $ti->id)->set('payAmount', '5000000')->set('payRef', 'CRDB TT 991')->call('savePay')->assertHasNoErrors();
        $this->assertSame('part_paid', $ti->fresh()->status);
        Livewire::test(Index::class)->call('startPay', $ti->id)->call('savePay')->assertHasNoErrors();
        $this->assertSame('paid', $ti->fresh()->status);
        $this->get(route('print.insurance', $ti))->assertSee('PAID');
        $this->get(route('insurance.edit', $ti))->assertForbidden();
    }

    public function test_cancelling_a_tax_invoice_frees_the_proforma_and_rules(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $pf = $this->proforma();
        Livewire::withQueryParams(['from' => $pf->id])->test(Form::class)->call('save')->assertHasNoErrors();
        $ti = Doc::where('type', 'invoice')->first();

        Livewire::test(Index::class)->call('cancel', $ti->id);
        $this->assertSame('cancelled', $ti->fresh()->status);
        $this->assertSame('approved', $pf->fresh()->status);

        // required fields
        Livewire::withQueryParams([])->test(Form::class)->set('lines', [['description' => '', 'qty' => '1', 'rate' => '']])->call('save')
            ->assertHasErrors(['insurer_name', 'vehicle_reg', 'lines']);

        // insurer remembered: address fills in
        Livewire::withQueryParams([])->test(Form::class)->set('insurer_name', 'CRDB Insurance')->assertSet('insurer_address', 'P.O Box 268, Dar es Salaam, Tanzania');

        // staff without the permission
        $this->actingAs(User::factory()->role(User::STAFF)->create());
        $this->get(route('insurance.index'))->assertForbidden();
        $this->get(route('print.insurance', $pf))->assertForbidden();
    }

    public function test_insurer_from_customers_with_tin_and_vrn_and_new_ones_are_remembered(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $this->assertContains('Insurance', list_options('customer_type'));
        $jub = \App\Models\Customer::create(['code' => 'CUS-0901', 'name' => 'Jubilee Insurance', 'type' => 'Insurance', 'address' => 'P.O Box 20524, Dar es Salaam',
            'tin' => '100-200-300', 'vrn' => '40-012345-K', 'is_active' => true]);
        $owner = \App\Models\Customer::create(['code' => 'CUS-0902', 'name' => 'Mgosi', 'type' => 'Individual', 'phone' => '0710012069', 'is_active' => true]);
        \App\Models\Vehicle::create(['customer_id' => $owner->id, 'reg_no' => 'T 426 EJE', 'make' => 'Subaru', 'model' => 'Forester', 'year' => 2014, 'vin' => 'SJ5-0123']);

        Livewire::withQueryParams([])->test(Form::class)
            ->assertSee('Jubilee Insurance')->assertSee('T 426 EJE')               // insurer dropdown + vehicle list
            ->set('insurer_customer_id', (string) $jub->id)
            ->assertSet('insurer_name', 'Jubilee Insurance')->assertSet('insurer_tin', '100-200-300')->assertSet('insurer_vrn', '40-012345-K')
            ->set('vehicle_reg', 't 426 eje')->assertSet('vehicle', 'Subaru Forester (2014)')->assertSet('insured_name', 'Mgosi')->assertSet('chassis_no', 'SJ5-0123')
            ->set('lines', [['description' => 'Bonnet', 'qty' => '1', 'rate' => '1200000']])
            ->call('save')->assertHasNoErrors();
        $doc = Doc::latest('id')->first();
        $this->assertSame($jub->id, $doc->insurer_customer_id);
        $this->get(route('print.insurance', $doc))->assertDontSee('40-012345-K');      // the insurer's VRN is not printed

        // a new company typed by hand becomes an Insurance customer with its TIN and VRN
        Livewire::withQueryParams([])->test(Form::class)
            ->set('insurer_name', 'Alliance Insurance')->set('insurer_tin', '111-222-333')->set('insurer_vrn', '40-999-Z')
            ->set('vehicle_reg', 'T 100 ABC')->set('lines', [['description' => 'Door', 'qty' => '1', 'rate' => '500000']])
            ->call('save')->assertHasNoErrors();
        $new = \App\Models\Customer::where('name', 'Alliance Insurance')->first();
        $this->assertSame(['Insurance', '111-222-333', '40-999-Z'], [$new->type, $new->tin, $new->vrn]);
        Livewire::withQueryParams([])->test(Form::class)->assertSee('Alliance Insurance');
    }
}
