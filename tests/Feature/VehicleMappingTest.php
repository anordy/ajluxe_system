<?php

namespace Tests\Feature;

use App\Livewire\Parts\Index as PartsIndex;
use App\Livewire\Shop\Catalog;
use App\Livewire\Website\Cars;
use App\Models\CarEngine;
use App\Models\CarModel;
use App\Models\Part;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Vehicle database (make → model → engine), linking parts to cars, and the website using those links. */
class VehicleMappingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed();
    }

    public function test_starter_engines_and_engine_lines(): void
    {
        $hilux = CarModel::where('make', 'Toyota')->where('model', 'Hilux')->firstOrFail();
        $codes = $hilux->engines->pluck('code')->all();
        $this->assertContains('1KD-FTV', $codes);
        $this->assertSame('3.0 Diesel (1KD-FTV)', $hilux->engines->firstWhere('code', '1KD-FTV')->label());

        $e = CarEngine::parseLine('2.8 Diesel | 1gd-ftv | 2015-');
        $this->assertSame(['litres' => 2.8, 'fuel' => 'Diesel', 'code' => '1GD-FTV', 'year_from' => 2015, 'year_to' => null], $e);
        $this->assertSame('Hybrid', CarEngine::parseLine('1.5 H | LEB')['fuel']);
        $this->assertSame('Petrol', CarEngine::parseLine('1.3 | 2NZ-FE')['fuel']);
    }

    public function test_car_list_engines_editor_and_csv_import(): void
    {
        $this->actingAs(User::factory()->role(User::MANAGER)->create(), 'web');
        $ist = CarModel::where('model', 'IST')->firstOrFail();
        Livewire::test(Cars::class)->call('edit', $ist->id)->assertSet('form.engines', fn ($t) => str_contains($t, '2NZ-FE'))
            ->set('form.engines', "1.5 Petrol | 1NZ-FE | 2002-2016\n1.3 Petrol | 2NZ-FE")->call('save')->assertHasNoErrors();
        $this->assertSame(2002, $ist->engines()->where('code', '1NZ-FE')->value('year_from'));

        $csv = "make,model,engine_code,litres,fuel,year_from,year_to\nToyota,Hilux,1GD-FTV,2.8,Diesel,2015,\nGreat Wall,Wingle 5,GW4D20,2.0,diesel,2011,2018\n,NoMake,,,,,\n";
        $this->post(route('website.cars.import'), ['file' => UploadedFile::fake()->createWithContent('cars.csv', $csv)])
            ->assertRedirect(route('website.cars'))->assertSessionHas('toast', fn ($t) => str_contains($t['message'], '1 new cars, 1 new engines, 1 rows skipped'));
        $this->assertTrue(CarModel::where('make', 'Great Wall')->where('model', 'Wingle 5')->exists());
        $this->assertSame('Diesel', CarEngine::where('code', 'GW4D20')->value('fuel'));

        // staff without the manager role cannot import
        $this->actingAs(User::factory()->role(User::STAFF)->create(), 'web');
        $this->post(route('website.cars.import'))->assertForbidden();
    }

    public function test_parts_link_to_cars_and_the_website_finds_them(): void
    {
        $this->actingAs(User::factory()->role(User::MANAGER)->create(), 'web');
        $part = Part::create(['sku' => 'FLT-9', 'name' => 'Diesel Fuel Filter', 'category' => 'Filters', 'unit' => 'Pcs', 'purchase_price' => 10000,
            'selling_price' => 20000, 'stock_qty' => 5, 'is_active' => true, 'show_online' => true]);
        $hilux = CarModel::where('make', 'Toyota')->where('model', 'Hilux')->first();
        $kd = $hilux->engines()->where('code', '1KD-FTV')->first();
        $fortuner = CarModel::where('make', 'Toyota')->where('model', 'Fortuner')->first();

        Livewire::test(PartsIndex::class)->call('edit', $part->id)
            ->set('fitMake', 'Toyota')->set('fitModel', (string) $hilux->id)->set('fitEngine', (string) $kd->id)->call('addFit')
            ->set('fitModel', (string) $fortuner->id)->call('addFit')                   // all engines
            ->set('fitModel', (string) $fortuner->id)->set('fitEngine', (string) $fortuner->engines()->first()->id)->call('addFit')->assertHasErrors('fitModel')
            ->assertSee('3.0 Diesel (1KD-FTV)')->assertSee('Toyota Fortuner all years')
            ->call('save')->assertHasNoErrors();
        $this->assertSame(2, $part->fitments()->count());

        // the view icon shows the details, with engines for staff
        Livewire::test(PartsIndex::class)->call('view', $part->id)->assertSet('showView', true)->assertSee('– 3.0 Diesel (1KD-FTV)');

        // website: found by make and model, and shows make and model only (no engines)
        Livewire::test(Catalog::class)->set('make', 'Toyota')->set('model', 'Fortuner')->assertSee('Diesel Fuel Filter')
            ->assertSee('Fits Toyota Hilux, Toyota Fortuner');
        Livewire::test(Catalog::class)->set('make', 'Nissan')->assertDontSee('Diesel Fuel Filter');
        $this->get(route('shop.product', [$part, $part->slug()]))->assertSee('Toyota Hilux, Toyota Fortuner')->assertDontSee('1KD-FTV');

        // the home page car picker only offers cars we have parts for
        $home = Livewire::test(\App\Livewire\Shop\Home::class);
        $home->assertViewHas('makes', fn ($makes) => in_array('Toyota', $makes, true) && ! in_array('Nissan', $makes, true));
        $home->set('make', 'Toyota')->assertViewHas('models', fn ($models) => in_array('Hilux', $models, true) && in_array('Fortuner', $models, true) && ! in_array('Prado', $models, true));
        // a part hidden from the website no longer puts its cars in the picker
        $part->update(['show_online' => false]);
        Livewire::test(\App\Livewire\Shop\Home::class)->assertViewHas('makes', fn ($makes) => ! in_array('Toyota', $makes, true));
    }

    public function test_year_dropdown_after_model_filters_parts(): void
    {
        $hilux = CarModel::where('make', 'Toyota')->where('model', 'Hilux')->first();
        $mk = fn ($name) => Part::create(['sku' => 'E-'.$name, 'name' => $name, 'category' => 'Filters', 'unit' => 'Pcs', 'purchase_price' => 1,
            'selling_price' => 2, 'stock_qty' => 5, 'is_active' => true, 'show_online' => true]);
        $old = $mk('Old Hilux Filter');
        $all = $mk('Every Hilux Wiper');
        $new = $mk('New Hilux Plug');
        \App\Models\PartVehicle::create(['part_id' => $old->id, 'car_model_id' => $hilux->id, 'year_from' => 2005, 'year_to' => 2015]);
        \App\Models\PartVehicle::create(['part_id' => $all->id, 'car_model_id' => $hilux->id]);
        \App\Models\PartVehicle::create(['part_id' => $new->id, 'car_model_id' => $hilux->id, 'year_from' => 2016]);

        // a part for all years makes every year selectable, newest first
        $years = \App\Support\ShopVehicles::years('Toyota', 'Hilux');
        $this->assertSame(now()->year, $years[0]);
        $this->assertContains(2010, $years);
        $this->assertContains(\App\Support\ShopVehicles::FIRST_YEAR, $years);

        // home: make → model → year, then on to the shop with the year
        Livewire::test(\App\Livewire\Shop\Home::class)->set('make', 'Toyota')->set('model', 'Hilux')
            ->assertSee('Any year')->set('year', '2010')->call('findParts')
            ->assertRedirect(route('shop.catalog', ['make' => 'Toyota', 'model' => 'Hilux', 'year' => 2010]));

        // shop: the year narrows the list; "all years" parts stay
        Livewire::test(Catalog::class)->set('make', 'Toyota')->set('model', 'Hilux')->set('year', '2010')
            ->assertSee('Old Hilux Filter')->assertSee('Every Hilux Wiper')->assertDontSee('New Hilux Plug')->assertSee('Year 2010')
            ->set('year', '2019')->assertDontSee('Old Hilux Filter')->assertSee('New Hilux Plug')
            ->set('model', 'Fortuner')->assertSet('year', '');

        // without the all-years part only the linked years are offered
        $all->fitments()->delete();
        $years = \App\Support\ShopVehicles::years('Toyota', 'Hilux');
        $this->assertContains(2005, $years);
        $this->assertContains(2019, $years);
        $this->assertNotContains(2004, $years);
    }

    public function test_existing_links_take_the_engine_or_car_years(): void
    {
        $hilux = CarModel::where('make', 'Toyota')->where('model', 'Hilux')->first();
        $engine = $hilux->engines()->first();
        $engine->update(['year_from' => 2004, 'year_to' => 2015]);
        $hilux->update(['year_from' => 1998, 'year_to' => null]);
        $fortuner = CarModel::where('make', 'Toyota')->where('model', 'Fortuner')->first();
        $fortuner->update(['year_from' => null, 'year_to' => null]);
        $p = Part::create(['sku' => 'M-1', 'name' => 'Mig', 'category' => 'Filters', 'unit' => 'Pcs', 'purchase_price' => 1, 'selling_price' => 2, 'is_active' => true]);

        // put the table back as it was before years, add links the old way, then run the migration
        $migration = require database_path('migrations/2026_12_01_000200_add_years_to_part_vehicles.php');
        $migration->down();
        \Illuminate\Support\Facades\DB::table('part_vehicles')->insert([
            ['part_id' => $p->id, 'car_model_id' => $hilux->id, 'car_engine_id' => $engine->id, 'created_at' => now(), 'updated_at' => now()],
            ['part_id' => $p->id, 'car_model_id' => $hilux->id, 'car_engine_id' => null, 'created_at' => now(), 'updated_at' => now()],
            ['part_id' => $p->id, 'car_model_id' => $fortuner->id, 'car_engine_id' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $migration->up();

        $rows = \App\Models\PartVehicle::where('part_id', $p->id)->get();
        $this->assertSame([2004, 2015], [$rows->firstWhere('car_engine_id', $engine->id)->year_from, $rows->firstWhere('car_engine_id', $engine->id)->year_to]);
        $this->assertSame([1998, null], [$rows->where('car_model_id', $hilux->id)->firstWhere('car_engine_id', null)->year_from, $rows->where('car_model_id', $hilux->id)->firstWhere('car_engine_id', null)->year_to]);
        $this->assertNull($rows->firstWhere('car_model_id', $fortuner->id)->year_from);       // no years anywhere: all years
        $this->assertTrue(Part::fits('Toyota', 'Hilux', 2010)->whereKey($p->id)->exists());
    }

    public function test_category_quick_search_dashboard_order_and_out_of_stock(): void
    {
        $this->seed(\Database\Seeders\DemoShopSeeder::class);
        $home = $this->get('/')->assertOk()->assertSee('Quick search by category')->assertSee('Spark Plugs');
        $this->get('/shop')->assertOk()->assertSee('Quick search by category');
        $this->get('/shop?category=Filters')->assertOk()->assertDontSee('Quick search by category');

        Part::where('name', 'Dashboard Phone Holder')->update(['stock_qty' => 0]);
        $this->get('/shop?category=Car+Accessories')->assertSee('text-red-700', false);

        $this->actingAs(User::factory()->role(User::ADMIN)->create(), 'web');
        $this->get(route('dashboard'))->assertOk()->assertSee('Where spare parts are sold')->assertDontSee('In the Workshop');
    }
}
