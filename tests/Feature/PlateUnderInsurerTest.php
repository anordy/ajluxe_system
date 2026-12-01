<?php

namespace Tests\Feature;

use App\Livewire\Insurance\Form;
use App\Livewire\Vehicles\Form as VehicleForm;
use App\Models\Customer;
use App\Models\InsuranceDocument as Doc;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The same plate under its owner and under insurance companies; the insurance form lists the insurer's cars. */
class PlateUnderInsurerTest extends TestCase
{
    use RefreshDatabase;

    public function test_plate_can_be_added_again_only_under_an_insurance_company(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $mgosi = Customer::create(['code' => 'CUS-1', 'name' => 'Mgosi', 'type' => 'Individual', 'is_active' => true]);
        $juma = Customer::create(['code' => 'CUS-2', 'name' => 'Juma', 'type' => 'Individual', 'is_active' => true]);
        $crdb = Customer::create(['code' => 'CUS-3', 'name' => 'CRDB Insurance', 'type' => 'Insurance', 'is_active' => true]);
        Vehicle::create(['customer_id' => $mgosi->id, 'reg_no' => 'T 426 EJE', 'make' => 'Subaru', 'model' => 'Forester']);

        $add = fn ($c, $reg) => Livewire::test(VehicleForm::class)->call('open', null, $c->id)->set('form.reg_no', $reg)->call('save');

        $add($crdb, 't 426 eje')->assertHasNoErrors();                         // under the insurer: allowed
        $add($crdb, 'T 426 EJE')->assertHasErrors('form.reg_no');              // twice under the same insurer: no
        $add($juma, 'T 426 EJE')->assertHasErrors('form.reg_no')               // a second person: no
            ->assertSee('already registered under Mgosi');
        $this->assertSame(2, Vehicle::plate('T426EJE')->count());
        $this->assertSame($mgosi->id, Vehicle::ownerRecord('T 426 EJE')->customer_id);
    }

    public function test_insurance_form_lists_the_insurers_cars_and_saves_new_ones_under_it(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $mgosi = Customer::create(['code' => 'CUS-1', 'name' => 'Mgosi', 'type' => 'Individual', 'phone' => '0710012069', 'is_active' => true]);
        $crdb = Customer::create(['code' => 'CUS-3', 'name' => 'CRDB Insurance', 'type' => 'Insurance', 'is_active' => true]);
        $jub = Customer::create(['code' => 'CUS-4', 'name' => 'Jubilee Insurance', 'type' => 'Insurance', 'is_active' => true]);
        Vehicle::create(['customer_id' => $mgosi->id, 'reg_no' => 'T 426 EJE', 'make' => 'Subaru', 'model' => 'Forester', 'year' => 2014, 'vin' => 'SJ5-1']);
        Vehicle::create(['customer_id' => $jub->id, 'reg_no' => 'T 900 XYZ', 'make' => 'Toyota', 'model' => 'IST']);

        $lw = Livewire::withQueryParams([])->test(Form::class)->set('insurer_customer_id', (string) $crdb->id)
            ->assertViewHas('vehicles', fn ($v) => $v->isEmpty())                // CRDB has no cars yet
            ->set('vehicle_reg', 'T 426 EJE')
            ->assertSet('vehicle', 'Subaru Forester (2014)')->assertSet('insured_name', 'Mgosi')->assertSet('insured_phone', '0710012069')
            ->set('lines', [['description' => 'Bonnet', 'qty' => '1', 'rate' => '1000']])->call('save')->assertHasNoErrors();

        // the car is now kept under CRDB too, the owner's record is untouched
        $this->assertTrue(Vehicle::plate('T 426 EJE')->where('customer_id', $crdb->id)->exists());
        $this->assertSame($mgosi->id, Vehicle::ownerRecord('T 426 EJE')->customer_id);
        Livewire::withQueryParams([])->test(Form::class)->set('insurer_customer_id', (string) $crdb->id)
            ->assertViewHas('vehicles', fn ($v) => $v->pluck('reg_no')->all() === ['T 426 EJE']);
        Livewire::withQueryParams([])->test(Form::class)->set('insurer_customer_id', (string) $jub->id)
            ->assertViewHas('vehicles', fn ($v) => $v->pluck('reg_no')->all() === ['T 900 XYZ']);

        // a second claim for the same car does not add it twice
        Livewire::withQueryParams([])->test(Form::class)->set('insurer_customer_id', (string) $crdb->id)->set('vehicle_reg', 'T 426 EJE')
            ->set('lines', [['description' => 'Door', 'qty' => '1', 'rate' => '1000']])->call('save')->assertHasNoErrors();
        $this->assertSame(2, Vehicle::plate('T 426 EJE')->count());
        $this->assertSame(2, Doc::count());
    }

    public function test_cars_without_a_plate_share_no_plate_and_are_told_apart_by_chassis(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $dealer = Customer::create(['code' => 'CUS-7', 'name' => 'Imports Ltd', 'type' => 'Company', 'is_active' => true]);
        $juma = Customer::create(['code' => 'CUS-8', 'name' => 'Juma', 'type' => 'Individual', 'is_active' => true]);
        $add = fn ($c, $reg, $vin = '') => Livewire::test(VehicleForm::class)->call('open', null, $c->id)
            ->set('form.reg_no', $reg)->set('form.vin', $vin)->call('save');

        $this->assertSame('NO PLATE', Vehicle::normalizeReg('n/a'));
        $this->assertSame('NO PLATE', Vehicle::normalizeReg('No  plate'));
        $this->assertSame('T 123 ABC', Vehicle::normalizeReg('t 123 abc'));

        $add($dealer, 'NO PLATE')->assertHasErrors('form.vin');                // chassis needed
        $add($dealer, 'NO PLATE', 'SJ5-0001')->assertHasNoErrors();
        $add($dealer, 'none', 'SJ5-0002')->assertHasNoErrors();                // same customer, second car
        $add($juma, 'N/A', 'ZRE-777')->assertHasNoErrors();                    // another customer
        $this->assertSame(3, Vehicle::where('reg_no', 'NO PLATE')->count());
        $this->assertNull(Vehicle::ownerRecord('NO PLATE'));

        // later the car gets its real plate
        $v = Vehicle::where('vin', 'SJ5-0001')->first();
        Livewire::test(VehicleForm::class)->call('open', $v->id)->set('form.reg_no', 'T 555 KLM')->call('save')->assertHasNoErrors();
        $this->assertSame('T 555 KLM', $v->fresh()->reg_no);

        // insurance: no plate needs a chassis, and nothing is guessed from other no-plate cars
        $crdb = Customer::create(['code' => 'CUS-9', 'name' => 'CRDB Insurance', 'type' => 'Insurance', 'is_active' => true]);
        Livewire::withQueryParams([])->test(Form::class)->set('insurer_customer_id', (string) $crdb->id)->set('vehicle_reg', 'no plate')
            ->assertSet('vehicle_reg', 'NO PLATE')->assertSet('insured_name', '')
            ->set('lines', [['description' => 'Bumper', 'qty' => '1', 'rate' => '1000']])->call('save')->assertHasErrors('chassis_no')
            ->set('chassis_no', 'ZRE-777')->set('vehicle', 'Toyota Corolla')->call('save')->assertHasNoErrors();
        $this->assertTrue(Vehicle::where('customer_id', $crdb->id)->where('vin', 'ZRE-777')->exists());
    }

    public function test_a_car_without_plate_cannot_be_entered_twice_by_chassis(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $a = Customer::create(['code' => 'CUS-7', 'name' => 'Port Dealer', 'type' => 'Company', 'is_active' => true]);
        $b = Customer::create(['code' => 'CUS-8', 'name' => 'Baraka', 'type' => 'Individual', 'is_active' => true]);
        $ins = Customer::create(['code' => 'CUS-9', 'name' => 'NIC Insurance', 'type' => 'Insurance', 'is_active' => true]);
        $add = fn ($c, $vin) => Livewire::test(VehicleForm::class)->call('open', null, $c->id)
            ->set('form.reg_no', 'NO PLATE')->set('form.vin', $vin)->set('form.make', 'Subaru')->call('save');

        $add($a, 'SJ5-7777')->assertHasNoErrors();
        $add($a, 'sj5-7777')->assertHasErrors('form.vin');                       // same car twice
        $add($b, 'SJ5-7777')->assertHasErrors('form.vin')->assertSee('Port Dealer');
        $add($ins, 'SJ5-7777')->assertHasNoErrors();                              // insurer's copy is fine
        $add($a, 'SJ5-8888')->assertHasNoErrors();                                // another car without plate
        $this->assertSame('NO PLATE (SJ5-8888) · Subaru', Vehicle::where('vin', 'SJ5-8888')->first()->title());
    }
}
