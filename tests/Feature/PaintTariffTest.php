<?php

namespace Tests\Feature;

use App\Livewire\Insurance\Form;
use App\Livewire\JobCards\Show;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\JobCardManager;
use App\Support\Tariff;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** The garage paint rules from the price list (AJ_Price_Tarrif). */
class PaintTariffTest extends TestCase
{
    use RefreshDatabase;

    public function test_rules_one_part_two_to_four_five_plus_and_full_car(): void
    {
        $this->seed();

        // 1 part: single price (spray booth, our painter: bumper 20,000)
        $q = Tariff::quote('S', 'I', ['FB' => 1]);
        $this->assertSame(20000.0, $q['total']);
        $this->assertStringContainsString('Front bumper', $q['lines'][0]['description']);

        // 2 parts, workshop our painter: fender 10,000 + mudguard 10,000 = 20,000 < 30,000 → parts added up
        $q = Tariff::quote('W', 'I', ['FD' => 1, 'MG' => 1]);
        $this->assertSame(20000.0, $q['total']);
        $this->assertStringContainsString('lower than the 2 – 4 parts', $q['rule']);

        // 3 parts, spray booth outside painter: 25,000 × 3 = 75,000 > 50,000 → the 2–4 parts (half car) price, all parts named
        $q = Tariff::quote('S', 'E', ['FB' => 1, 'BN' => 1, 'DR' => 1]);
        $this->assertSame(50000.0, $q['total']);
        $this->assertSame('Painting – Front bumper, Bonnet, Door (3 parts)', $q['lines'][0]['description']);

        // 2 doors + bonnet = 3 parts
        $q = Tariff::quote('W', 'E', ['DR' => 2, 'BN' => 1]);
        $this->assertSame(35000.0, $q['total']);                // 60,000 added up vs 35,000
        $this->assertStringContainsString('Door ×2', $q['lines'][0]['description']);

        // 5+ parts: full car minus 10,000 (workshop our painter: 50,000)
        $this->assertSame(50000.0, Tariff::quote('W', 'I', ['FB' => 1, 'BB' => 1, 'BN' => 1, 'RF' => 1, 'DR' => 1])['total']);

        // full car + extras: spray booth our painter 80,000 + 2 mirrors 10,000 + full polish 15,000
        $q = Tariff::quote('S', 'I', ['DR' => 3], true, ['PNT-MIR' => 2, 'PNT-POLF' => 1]);
        $this->assertSame(105000.0, $q['total']);
        $this->assertCount(3, $q['lines']);
    }

    public function test_painting_tab_on_job_card_and_insurance_form(): void
    {
        $this->seed();
        $this->actingAs(User::factory()->role(User::MANAGER)->create());
        $c = Customer::create(['code' => 'CUS-1', 'name' => 'Mgosi', 'type' => 'Individual', 'is_active' => true]);
        $v = Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 426 EJE', 'make' => 'Subaru']);
        $job = app(JobCardManager::class)->create(['customer_id' => $c->id, 'vehicle_id' => $v->id, 'complaints' => 'Paint', 'priority' => 'Normal']);

        Livewire::test(Show::class, ['jobCard' => $job])->call('openAdd', 'paint')->assertSee('Our painter (IP)')
            ->call('paintStep', 'FB', 1)->call('paintStep', 'BN', 1)->call('paintStep', 'DR', 1)->set('paintPainter', 'E')
            ->assertSee('50,000')->call('addPaintJob')->assertSet('paintParts', [])
            ->call('savePending')->assertHasNoErrors();
        $this->assertEquals(50000, (float) $job->fresh()->grand_total);
        $this->assertStringContainsString('Front bumper, Bonnet, Door', $job->items()->first()->description);

        Livewire::withQueryParams([])->test(Form::class)->set('showPaint', true)->set('paintArea', 'W')
            ->call('paintStep', 'FD', 1)->call('paintStep', 'MG', 1)->call('addPaintJob')
            ->assertSet('lines.0.rate', '20000')->assertSet('showPaint', false);
    }

    public function test_garage_charge_starts_at_zero_and_follows_the_same_rules(): void
    {
        $this->seed();
        \App\Models\Service::where('code', 'PNT-BN-SG')->update(['rate' => 50000]);      // bonnet set in Services
        $this->assertSame(0.0, (float) \App\Models\Service::where('code', 'PNT-DR-WG')->value('rate'));

        // nothing set yet: 0 and a warning
        $q = Tariff::quote('W', 'G', ['DR' => 1]);
        $this->assertSame(0.0, $q['total']);
        $this->assertTrue($q['unpriced']);
        $this->assertSame('Painting – Door', $q['lines'][0]['description']);      // no "(workshop, garage charge)" 

        // one part set → its price
        $q = Tariff::quote('S', 'G', ['BN' => 1]);
        $this->assertSame(50000.0, $q['total']);
        $this->assertFalse($q['unpriced']);

        // 2 – 4 parts price still 0 → parts added up, never 0
        \App\Models\Service::where('code', 'PNT-FB-SG')->update(['rate' => 40000]);
        $q = Tariff::quote('S', 'G', ['BN' => 1, 'FB' => 1]);
        $this->assertSame(90000.0, $q['total']);
        // once set and lower, the package price wins
        \App\Models\Service::where('code', 'PNT-J24-SG')->update(['rate' => 70000]);
        $this->assertSame(70000.0, Tariff::quote('S', 'G', ['BN' => 1, 'FB' => 1])['total']);

        // running the seeder again keeps the prices set by hand
        $this->seed(\Database\Seeders\GarageTariffSeeder::class);
        $this->assertSame(50000.0, (float) \App\Models\Service::where('code', 'PNT-BN-SG')->value('rate'));
    }

    public function test_panel_beating_is_typed_by_the_damage_and_old_wording_is_cleaned(): void
    {
        $this->seed();
        $this->assertEquals(0, (float) \App\Models\Service::where('name', 'Panel Beating')->value('rate'));

        $q = Tariff::quote('S', 'I', ['BN' => 1], false, [], 120000);
        $this->assertSame('Panel beating', $q['lines'][1]['description']);
        $this->assertEquals(120000, $q['lines'][1]['rate']);
        $this->assertEquals($q['lines'][0]['rate'] + 120000, $q['total']);
        // panel beating alone is enough
        $this->assertCount(1, Tariff::quote('S', 'I', [], false, [], 50000)['lines']);
        $this->assertSame([], Tariff::quote('S', 'I', [], false, [], 0)['lines']);

        // lines saved before keep working once the wording is cleaned
        $m = require database_path('migrations/2026_12_04_000200_painting_wording_panel_beating.php');
        $c = \App\Models\Customer::create(['code' => 'C1', 'name' => 'X', 'type' => 'Individual', 'is_active' => true]);
        $v = \App\Models\Vehicle::create(['customer_id' => $c->id, 'reg_no' => 'T 343 ENU', 'make' => 'Mitsubishi']);
        $this->actingAs(\App\Models\User::factory()->role(\App\Models\User::ADMIN)->create());
        $job = app(\App\Services\JobCardManager::class)->create(['customer_id' => $c->id, 'vehicle_id' => $v->id, 'complaints' => 'Paint', 'priority' => 'Normal']);
        $item = $job->items()->create(['type' => 'service', 'description' => 'Painting – Front bumper, Door (2 parts) (spray booth, garage charge)', 'qty' => 1, 'rate' => 350000, 'amount' => 350000, 'cost' => 0]);
        $m->up();
        $this->assertSame('Painting – Front bumper, Door (2 parts)', $item->fresh()->description);
    }
}
