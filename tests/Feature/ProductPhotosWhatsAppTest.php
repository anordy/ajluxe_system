<?php

namespace Tests\Feature;

use App\Livewire\Parts\Index;
use App\Models\Part;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class ProductPhotosWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==';

    private function part(): Part
    {
        $p = Part::create(['sku' => 'PRT-0099', 'name' => 'Engine Oil 5W-30 5L', 'brand' => 'Atlantic', 'category' => 'Lubricants', 'unit' => 'Pcs',
            'purchase_price' => 100000, 'selling_price' => 150000, 'is_active' => true, 'show_online' => true, 'oem_no' => 'QU-5W30']);
        $p->forceFill(['stock_qty' => 5])->save();

        return $p;
    }

    public function test_up_to_three_more_photos_are_saved_and_can_be_removed(): void
    {
        Storage::fake('public');
        $this->seed();
        $this->actingAs(User::where('role', 'admin')->first());
        $p = $this->part();

        Livewire::test(Index::class)->call('edit', $p->id)
            ->set('extraData', [self::PNG, self::PNG, self::PNG, self::PNG])     // a fourth extra is ignored
            ->call('save')->assertHasNoErrors();
        $gallery = $p->fresh()->galleryPaths();
        $this->assertCount(3, $gallery);
        foreach ($gallery as $path) {
            Storage::disk('public')->assertExists($path);
        }

        Livewire::test(Index::class)->call('edit', $p->id)->assertSet('gallery', $gallery)
            ->call('removeExtraPhoto', 0)->call('save')->assertHasNoErrors();
        $this->assertCount(2, $p->fresh()->galleryPaths());
        Storage::disk('public')->assertMissing($gallery[0]);
    }

    public function test_product_page_shows_all_photos_and_whatsapp_order_button(): void
    {
        Storage::fake('public');
        $this->seed();
        config(['ajluxe.launch_at' => null]);
        Settings::set(['whatsapp' => '0716 121 689']);
        $p = $this->part();
        $p->forceFill(['image_path' => 'parts/main.jpg', 'gallery' => ['parts/b.jpg', 'parts/c.jpg']])->save();

        $this->get(route('shop.product', [$p, $p->slug()]))->assertOk()
            ->assertSee('parts/main.jpg')->assertSee('parts/b.jpg')->assertSee('parts/c.jpg')
            ->assertSee('Next photo')
            ->assertSee('https://wa.me/255716121689', false)->assertSee('Order on WhatsApp')
            ->assertSee('I would like to order')->assertSee('QU-5W30')->assertSee('whatsapp_order', false);

        $p->forceFill(['stock_qty' => 0])->save();
        $this->get(route('shop.product', [$p, $p->slug()]))->assertSee('Ask on WhatsApp');
    }
}
